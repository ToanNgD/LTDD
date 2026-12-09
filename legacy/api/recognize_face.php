<?php
header('Content-Type: application/json; charset=utf-8');

require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin', 'employee']);

const FACE_SERVICE_TIMEOUT = 10;
const FACE_MIN_EMBED_DIM = 64;
const FACE_MAX_EMBED_DIM = 8192;  // LBP 4096-dim embeddings
// Embeddings are L2-normalized 4096-dim LBP histogram vectors (Haar face crop).
// Euclidean distance: same person ≈ 0.20–0.55, different people ≈ 0.75+.
const FACE_DISTANCE_THRESHOLD = 0.55;           // "verified" match (high confidence)
const FACE_FALLBACK_DISTANCE_THRESHOLD = 0.68;  // "fallback" match (lower confidence)
// Ratio test: best/second-best ratio must be below this to prove unambiguous match.
const FACE_MATCH_RATIO = 0.78;
const FACE_PREPROCESS_WIDTH = 320;
const FACE_PREPROCESS_HEIGHT = 320;
const FACE_HAAR_SCRIPT_TIMEOUT = 15;

function decode_data_url_image(string $dataUrl): ?array {
    if (!preg_match('/^data:image\/(png|jpeg|jpg);base64,/', $dataUrl, $match)) {
        return null;
    }

    $binary = base64_decode((string)preg_replace('/^data:image\/(png|jpeg|jpg);base64,/', '', $dataUrl), true);
    if ($binary === false) {
        return null;
    }

    return [$binary, strtolower($match[1]) === 'jpeg' ? 'jpg' : strtolower($match[1])];
}

function encode_gd_image_to_data_url($image, string $format = 'jpg'): ?string {
    if (!$image) {
        return null;
    }

    ob_start();
    $ok = ($format === 'png') ? imagepng($image) : imagejpeg($image, null, 90);
    $data = ob_get_clean();

    if (!$ok || $data === false) {
        return null;
    }

    $mime = $format === 'png' ? 'image/png' : 'image/jpeg';
    return 'data:' . $mime . ';base64,' . base64_encode($data);
}

function detect_face_rect_with_haar(string $dataUrl, ?string &$error = null): ?array {
    $decoded = decode_data_url_image($dataUrl);
    if ($decoded === null) {
        $error = 'Du lieu anh khong hop le.';
        return null;
    }

    [$binary] = $decoded;
    $tempImage = tempnam(sys_get_temp_dir(), 'haar_face_');
    if ($tempImage === false) {
        $error = 'Khong tao duoc tep tam.';
        return null;
    }

    $tempPath = $tempImage . '.jpg';
    @unlink($tempImage);
    if (@file_put_contents($tempPath, $binary) === false) {
        $error = 'Khong ghi duoc anh tam.';
        return null;
    }

    $script = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'face_detection_haar.py';
    if (!is_file($script)) {
        @unlink($tempPath);
        $error = 'Khong tim thay script Haar Cascade.';
        return null;
    }

    $projectRoot  = dirname(__DIR__);
    $venvPy       = $projectRoot . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'Scripts' . DIRECTORY_SEPARATOR . 'python.exe';
    $venvPyUnix   = $projectRoot . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'bin'     . DIRECTORY_SEPARATOR . 'python3';
    $scriptArg    = escapeshellarg($script) . ' --image ' . escapeshellarg($tempPath);

    $commands = [];
    $pythonEnv = getenv('PYTHON_EXECUTABLE');
    if (is_string($pythonEnv) && trim($pythonEnv) !== '') {
        $commands[] = '"' . str_replace('"', '\\"', trim($pythonEnv)) . '" ' . $scriptArg;
    }
    if (is_file($venvPy))     $commands[] = '"' . $venvPy     . '" ' . $scriptArg;
    if (is_file($venvPyUnix)) $commands[] = '"' . $venvPyUnix . '" ' . $scriptArg;
    $commands[] = 'python3 ' . $scriptArg;
    $commands[] = 'python '  . $scriptArg;
    $commands[] = 'py -3 '   . $scriptArg;
    $commands[] = 'py '      . $scriptArg;

    $output = null;
    foreach ($commands as $command) {
        $candidateOutput = @shell_exec($command . ' 2>&1');
        if (is_string($candidateOutput) && trim($candidateOutput) !== '') {
            $output = trim($candidateOutput);
            break;
        }
    }

    @unlink($tempPath);

    if (!is_string($output) || $output === '') {
        $error = 'Khong goi duoc Haar Cascade detector.';
        return null;
    }

    $json = json_decode($output, true);
    if (!is_array($json) || ($json['status'] ?? '') !== 'success') {
        $error = is_array($json) ? ($json['message'] ?? 'Khong phat hien duoc khuon mat.') : 'Khong phat hien duoc khuon mat.';
        return null;
    }

    $rect = $json['primary_face'] ?? null;
    if (!is_array($rect) || !isset($rect['x'], $rect['y'], $rect['w'], $rect['h'])) {
        $error = 'Khong phat hien duoc khuon mat.';
        return null;
    }

    return [
        'rect' => [
            'x' => (int)$rect['x'],
            'y' => (int)$rect['y'],
            'w' => (int)$rect['w'],
            'h' => (int)$rect['h']
        ],
        'faces' => $json['faces'] ?? []
    ];
}

function preprocess_snapshot_for_recognition(string $dataUrl): array {
    $decoded = decode_data_url_image($dataUrl);
    if ($decoded === null) {
        return ['image' => null, 'rect' => null, 'faces' => [], 'error' => 'Du lieu anh khong hop le.'];
    }

    [$binary] = $decoded;
    $source = @imagecreatefromstring($binary);
    if (!$source) {
        return ['image' => null, 'rect' => null, 'faces' => [], 'error' => 'Khong doc duoc anh dau vao.'];
    }

    $detection = detect_face_rect_with_haar($dataUrl, $detectError);
    if ($detection === null) {
        imagedestroy($source);
        return ['image' => null, 'rect' => null, 'faces' => [], 'error' => $detectError ?: 'Khong phat hien duoc khuon mat.'];
    }

    $rect = $detection['rect'];
    $width = imagesx($source);
    $height = imagesy($source);
    if ($width <= 0 || $height <= 0) {
        imagedestroy($source);
        return ['image' => null, 'rect' => $rect, 'faces' => $detection['faces'], 'error' => 'Kich thuoc anh khong hop le.'];
    }

    $paddingX = (int)max(4, round($rect['w'] * 0.10));
    $paddingY = (int)max(4, round($rect['h'] * 0.12));
    $cropX = max(0, $rect['x'] - $paddingX);
    $cropY = max(0, $rect['y'] - $paddingY);
    $cropW = min($width - $cropX, $rect['w'] + ($paddingX * 2));
    $cropH = min($height - $cropY, $rect['h'] + ($paddingY * 2));

    if ($cropW <= 0 || $cropH <= 0) {
        imagedestroy($source);
        return ['image' => null, 'rect' => $rect, 'faces' => $detection['faces'], 'error' => 'Vung khuon mat khong hop le.'];
    }

    $cropped = imagecrop($source, [
        'x' => $cropX,
        'y' => $cropY,
        'width' => $cropW,
        'height' => $cropH
    ]);
    if (!$cropped) {
        $cropped = $source;
    }

    $target = imagecreatetruecolor(FACE_PREPROCESS_WIDTH, FACE_PREPROCESS_HEIGHT);
    if (!$target) {
        if ($cropped !== $source) {
            imagedestroy($cropped);
        }
        imagedestroy($source);
        return ['image' => null, 'rect' => $rect, 'faces' => $detection['faces'], 'error' => 'Khong tao duoc anh xu ly.'];
    }

    imagecopyresampled($target, $cropped, 0, 0, 0, 0, FACE_PREPROCESS_WIDTH, FACE_PREPROCESS_HEIGHT, imagesx($cropped), imagesy($cropped));
    // Keep color: MediaPipe FaceMesh requires RGB, grayscale breaks landmark detection.

    $processed = encode_gd_image_to_data_url($target, 'jpg');
    if ($cropped !== $source) {
        imagedestroy($cropped);
    }
    imagedestroy($source);
    imagedestroy($target);

    return [
        'image' => $processed ?: null,
        'rect' => $rect,
        'faces' => $detection['faces'],
        'error' => $processed ? null : 'Khong chuyen duoc anh sang dang xu ly.'
    ];
}

function request_embedding_from_service(string $dataUrl, ?string &$error = null): ?array {
    $decoded = decode_data_url_image($dataUrl);
    if ($decoded === null) {
        $error = 'Dữ liệu ảnh không hợp lệ.';
        return null;
    }

    [$binary] = $decoded;
    $tempRaw = tempnam(sys_get_temp_dir(), 'embed_img_');
    if ($tempRaw === false) { $error = 'Không tạo được file tạm.'; return null; }
    $tempPath = $tempRaw . '.jpg';
    @unlink($tempRaw);
    if (@file_put_contents($tempPath, $binary) === false) {
        $error = 'Không ghi được ảnh tạm.';
        return null;
    }

    $script = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'face_embedding_server.py';
    if (!is_file($script)) {
        @unlink($tempPath);
        $error = 'Không tìm thấy face_embedding_server.py.';
        return null;
    }

    $projectRoot2  = dirname(__DIR__);
    $venvPy2       = $projectRoot2 . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'Scripts' . DIRECTORY_SEPARATOR . 'python.exe';
    $venvPyUnix2   = $projectRoot2 . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'bin'     . DIRECTORY_SEPARATOR . 'python3';
    $scriptArg2    = escapeshellarg($script) . ' --image ' . escapeshellarg($tempPath);

    $commands = [];
    $pythonEnv = getenv('PYTHON_EXECUTABLE');
    if (is_string($pythonEnv) && trim($pythonEnv) !== '') {
        $commands[] = '"' . str_replace('"', '\\"', trim($pythonEnv)) . '" ' . $scriptArg2;
    }
    if (is_file($venvPy2))     $commands[] = '"' . $venvPy2     . '" ' . $scriptArg2;
    if (is_file($venvPyUnix2)) $commands[] = '"' . $venvPyUnix2 . '" ' . $scriptArg2;
    $commands[] = 'python3 ' . $scriptArg2;
    $commands[] = 'python '  . $scriptArg2;
    $commands[] = 'py -3 '   . $scriptArg2;
    $commands[] = 'py '      . $scriptArg2;

    $output = null;
    foreach ($commands as $command) {
        $candidateOutput = @shell_exec($command . ' 2>&1');
        if (is_string($candidateOutput) && trim($candidateOutput) !== '') {
            $output = trim($candidateOutput);
            break;
        }
    }

    @unlink($tempPath);

    if (!is_string($output) || $output === '') {
        $error = 'Không gọi được Python. Kiểm tra .venv đã có mediapipe chưa.';
        return null;
    }

    // TensorFlow/MediaPipe prints INFO lines to stderr; with 2>&1 they pollute stdout.
    // Extract the last line that looks like JSON.
    $jsonLine = null;
    foreach (array_reverse(explode("\n", $output)) as $line) {
        $line = trim($line);
        if ($line !== '' && $line[0] === '{') { $jsonLine = $line; break; }
    }

    if ($jsonLine === null) {
        $error = 'Không tìm thấy JSON trong output Python: ' . substr($output, 0, 200);
        return null;
    }

    $json = json_decode($jsonLine, true);
    if (!is_array($json) || ($json['status'] ?? '') !== 'success') {
        $error = is_array($json) ? ($json['message'] ?? 'Lỗi embedding.') : 'JSON không hợp lệ.';
        return null;
    }

    $embedding = $json['embedding'] ?? null;
    if (!is_array($embedding)) { $error = 'Embedding không hợp lệ.'; return null; }

    $embedding = array_map('floatval', $embedding);
    $dim = count($embedding);
    if ($dim < FACE_MIN_EMBED_DIM || $dim > FACE_MAX_EMBED_DIM) {
        $error = "Kích thước embedding không hợp lệ: $dim chiều.";
        return null;
    }

    return $embedding;
}

function resize_image_for_embedding(string $dataUrl): ?string {
    $decoded = decode_data_url_image($dataUrl);
    if ($decoded === null) return null;
    [$binary] = $decoded;

    $source = @imagecreatefromstring($binary);
    if (!$source) return null;

    $w = imagesx($source);
    $h = imagesy($source);
    if ($w <= 0 || $h <= 0) { imagedestroy($source); return null; }

    $target = imagecreatetruecolor(FACE_PREPROCESS_WIDTH, FACE_PREPROCESS_HEIGHT);
    if (!$target) { imagedestroy($source); return null; }

    imagecopyresampled($target, $source, 0, 0, 0, 0, FACE_PREPROCESS_WIDTH, FACE_PREPROCESS_HEIGHT, $w, $h);
    // Keep color: MediaPipe requires RGB.
    imagedestroy($source);

    $result = encode_gd_image_to_data_url($target, 'jpg');
    imagedestroy($target);
    return $result ?: null;
}

function euclidean_distance(array $a, array $b): float {
    $sum = 0.0;
    $len = min(count($a), count($b));
    for ($i = 0; $i < $len; $i++) {
        $d = $a[$i] - $b[$i];
        $sum += $d * $d;
    }
    return sqrt($sum);
}

$input = json_decode(file_get_contents('php://input'), true);
$image = trim((string)($input['image'] ?? $input['snapshot_data_url'] ?? ''));

if ($image === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Thieu du lieu anh.']);
    exit;
}

// Send original frame directly — consistent with registration (register_face.php also sends raw frames).
// Haar-crop was causing embedding mismatch because landmarks shift between full-frame and cropped images.
$error = null;
$embedding = request_embedding_from_service($image, $error);

// If MediaPipe missed the face in original frame, try a center-crop resize as fallback.
if ($embedding === null) {
    $resized = resize_image_for_embedding($image);
    if ($resized !== null) {
        $embedding = request_embedding_from_service($resized, $error);
    }
}

if ($embedding === null) {
    http_response_code(422);
    echo json_encode(['status' => 'error', 'message' => 'Không nhận diện được khuôn mặt. Hãy đứng gần camera hơn và đảm bảo đủ ánh sáng.', 'detail' => $error]);
    exit;
}

$preprocessed = ['rect' => null, 'faces' => []];

try {
    $stmt = $conn->query(
        'SELECT u.id AS user_id, u.email, s.full_name, s.student_id_no, s.department, s.photo_path, f.face_encodings '
        . 'FROM user_face_data f '
        . 'JOIN users u ON u.id = f.user_id '
        . 'LEFT JOIN students s ON s.user_id = u.id '
        . 'WHERE u.is_approved = 1 AND u.is_blocked = 0'
    );

    // Per-user best distance: accumulate min distance to any stored embedding of each user.
    // This prevents a single outlier embedding from stealing the match.
    $perUser = [];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $encJson = $row['face_encodings'] ?? '';
        if ($encJson === '') continue;

        $encList = json_decode($encJson, true);
        if (!is_array($encList)) continue;
        if (isset($encList[0]) && is_numeric($encList[0])) $encList = [$encList];

        $uid = (int)$row['user_id'];
        $userMin = isset($perUser[$uid]) ? $perUser[$uid]['min_dist'] : PHP_FLOAT_MAX;

        foreach ($encList as $stored) {
            if (!is_array($stored)) continue;
            $distance = euclidean_distance($embedding, array_map('floatval', $stored));
            if ($distance < $userMin) $userMin = $distance;
        }

        $perUser[$uid] = ['user' => $row, 'min_dist' => $userMin];
    }

    // Sort candidates by ascending distance
    uasort($perUser, fn($a, $b) => $a['min_dist'] <=> $b['min_dist']);
    $sorted = array_values($perUser);

    $best         = $sorted[0]['user']     ?? null;
    $bestDistance = $sorted[0]['min_dist'] ?? null;

    // When only 1 person is enrolled there is no ratio test to catch ambiguous matches,
    // so apply the stricter primary threshold instead of the permissive fallback.
    $effectiveThreshold = (count($sorted) === 1)
        ? FACE_DISTANCE_THRESHOLD
        : FACE_FALLBACK_DISTANCE_THRESHOLD;

    if ($best === null || $bestDistance === null || $bestDistance > $effectiveThreshold) {
        echo json_encode([
            'status'   => 'error',
            'message'  => 'Không nhận diện được khuôn mặt. Hãy đứng gần camera hơn và đảm bảo đủ ánh sáng.',
            'distance' => $bestDistance
        ]);
        exit;
    }

    // Ratio test: if there is a second candidate, best match must be clearly closer.
    // Prevents false positives when two people's embeddings are nearly equidistant.
    if (count($sorted) >= 2) {
        $secondDistance = $sorted[1]['min_dist'];
        if ($secondDistance > 0 && ($bestDistance / $secondDistance) > FACE_MATCH_RATIO) {
            echo json_encode([
                'status'          => 'error',
                'message'         => 'Không nhận diện được rõ ràng. Vui lòng thử lại với đủ ánh sáng và nhìn thẳng vào camera.',
                'distance'        => $bestDistance,
                'second_distance' => $secondDistance,
                'ratio'           => round($bestDistance / $secondDistance, 3),
            ]);
            exit;
        }
    }

    $verified = $bestDistance <= FACE_DISTANCE_THRESHOLD;
    $confidenceBase = $verified ? FACE_DISTANCE_THRESHOLD : FACE_FALLBACK_DISTANCE_THRESHOLD;
    $confidence = max(0.0, min(1.0, 1.0 - ($bestDistance / $confidenceBase)));
    $name = $best['full_name'] ?: $best['email'];

    echo json_encode([
        'status' => 'success',
        'verified' => $verified,
        'matched_user' => [
            'user_id' => (int)$best['user_id'],
            'student_id_no' => $best['student_id_no'] ?? null,
            'name' => $name,
            'email' => $best['email'],
            'department' => $best['department'] ?? null,
            'avatar' => $best['photo_path'] ?: null,
            'confidence' => round($confidence * 100, 1),
            'match_quality' => $verified ? 'verified' : 'fallback'
        ],
        'distance' => $bestDistance,
        'confidence' => $confidence,
        'match_quality' => $verified ? 'verified' : 'fallback',
        'detected_face_rect' => $preprocessed['rect'] ?? null,
        'detected_faces' => $preprocessed['faces'] ?? []
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]);
}
?>