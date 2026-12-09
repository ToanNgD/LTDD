<?php
header('Content-Type: application/json; charset=utf-8');

require_once 'config.php';
require_once 'auth.php';

require_role(['employee', 'admin']);

const FACE_MIN_IMAGES = 8;
const FACE_MIN_EMBED_DIM = 64;
const FACE_MAX_EMBED_DIM = 8192;  // LBP 4096-dim embeddings
const FACE_SERVICE_TIMEOUT = 10;

function ensure_face_table(PDO $conn): void {
    $conn->exec(
        "CREATE TABLE IF NOT EXISTS user_face_data (\n"
        . "    id INT PRIMARY KEY AUTO_INCREMENT,\n"
        . "    user_id INT NOT NULL UNIQUE,\n"
        . "    face_encodings LONGTEXT NOT NULL COMMENT 'JSON array of face descriptors',\n"
        . "    sample_images LONGTEXT NULL COMMENT 'JSON array of sample image paths',\n"
        . "    registered_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,\n"
        . "    updated_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n"
        . "    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,\n"
        . "    INDEX idx_user (user_id)\n"
        . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

function decode_data_url_image(string $dataUrl, ?string &$ext = null): ?string {
    if (!preg_match('/^data:image\/(png|jpeg|jpg);base64,/', $dataUrl, $m)) {
        return null;
    }
    $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
    $base64 = preg_replace('/^data:image\/(png|jpeg|jpg);base64,/', '', $dataUrl);
    $binary = base64_decode((string)$base64, true);
    return ($binary === false) ? null : $binary;
}

function save_watermarked_image(string $dataUrl, string $folder, string $prefix): ?string {
    $ext = null;
    $binary = decode_data_url_image($dataUrl, $ext);
    if ($binary === null) {
        return null;
    }

    $image = @imagecreatefromstring($binary);
    if (!$image) {
        return null;
    }

    $w = imagesx($image);
    $h = imagesy($image);
    if ($w <= 0 || $h <= 0) {
        imagedestroy($image);
        return null;
    }

    $label = 'TS ' . date('Y-m-d H:i:s');
    $shadow = imagecolorallocatealpha($image, 0, 0, 0, 55);
    $text = imagecolorallocate($image, 255, 255, 255);
    $textY = max(10, $h - 20);
    imagefilledrectangle($image, 6, $textY - 4, min($w - 6, 260), $textY + 16, $shadow);
    imagestring($image, 3, 10, $textY, $label, $text);

    $dirAbs = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'faces' . DIRECTORY_SEPARATOR . $folder;
    if (!is_dir($dirAbs) && !@mkdir($dirAbs, 0777, true)) {
        imagedestroy($image);
        return null;
    }

    $name = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.jpg';
    $fileAbs = $dirAbs . DIRECTORY_SEPARATOR . $name;
    $ok = imagejpeg($image, $fileAbs, 88);
    imagedestroy($image);

    if (!$ok) {
        return null;
    }

    return 'assets/uploads/faces/' . $folder . '/' . $name;
}

function delete_stored_face_images(?string $jsonPaths): void {
    if (!$jsonPaths) {
        return;
    }

    $paths = json_decode($jsonPaths, true);
    if (!is_array($paths)) {
        return;
    }

    foreach ($paths as $relativePath) {
        if (!is_string($relativePath) || $relativePath === '') {
            continue;
        }

        $absolutePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        if (is_file($absolutePath)) {
            @unlink($absolutePath);
        }
    }
}

function decode_data_url_image_reg(string $dataUrl): ?array {
    if (!preg_match('/^data:image\/(png|jpeg|jpg);base64,/', $dataUrl, $match)) return null;
    $binary = base64_decode((string)preg_replace('/^data:image\/(png|jpeg|jpg);base64,/', '', $dataUrl), true);
    return $binary !== false ? [$binary] : null;
}

function request_embedding_from_service(string $dataUrl, ?string &$error = null): ?array {
    $decoded = decode_data_url_image_reg($dataUrl);
    if ($decoded === null) { $error = 'Dữ liệu ảnh không hợp lệ.'; return null; }

    [$binary] = $decoded;
    $tempRaw = tempnam(sys_get_temp_dir(), 'reg_img_');
    if ($tempRaw === false) { $error = 'Không tạo được file tạm.'; return null; }
    $tempPath = $tempRaw . '.jpg';
    @unlink($tempRaw);
    if (@file_put_contents($tempPath, $binary) === false) { $error = 'Không ghi được ảnh tạm.'; return null; }

    $script = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'face_embedding_server.py';
    if (!is_file($script)) { @unlink($tempPath); $error = 'Không tìm thấy face_embedding_server.py.'; return null; }

    // Build candidate Python executables — relative .venv first, then system-wide
    $projectRoot = dirname(__DIR__);
    $venvPy = $projectRoot . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'Scripts' . DIRECTORY_SEPARATOR . 'python.exe';
    $venvPyUnix = $projectRoot . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'python3';
    $scriptArg = escapeshellarg($script) . ' --image ' . escapeshellarg($tempPath);

    $commands = [];
    // Relative .venv (works on any machine as long as venv is set up)
    if (is_file($venvPy))     $commands[] = '"' . $venvPy     . '" ' . $scriptArg;
    if (is_file($venvPyUnix)) $commands[] = '"' . $venvPyUnix . '" ' . $scriptArg;
    // System-wide Python
    $commands[] = 'python3 '  . $scriptArg;
    $commands[] = 'python '   . $scriptArg;
    $commands[] = 'py -3 '    . $scriptArg;
    $commands[] = 'py '       . $scriptArg;

    // PYTHON_EXECUTABLE env var lets server admin override without editing code
    $pythonEnv = getenv('PYTHON_EXECUTABLE');
    if (is_string($pythonEnv) && trim($pythonEnv) !== '') {
        array_unshift($commands, '"' . str_replace('"', '\\"', trim($pythonEnv)) . '" ' . $scriptArg);
    }

    $output = null;
    foreach ($commands as $command) {
        $out = @shell_exec($command . ' 2>&1');
        if (is_string($out) && trim($out) !== '') { $output = trim($out); break; }
    }
    @unlink($tempPath);

    if (!is_string($output) || $output === '') { $error = 'Không gọi được Python.'; return null; }

    // TensorFlow INFO lines pollute stdout when using 2>&1 — extract last JSON line.
    $jsonLine = null;
    foreach (array_reverse(explode("\n", $output)) as $line) {
        $line = trim($line);
        if ($line !== '' && $line[0] === '{') { $jsonLine = $line; break; }
    }
    if ($jsonLine === null) { $error = 'Không tìm thấy JSON trong output: ' . substr($output, 0, 100); return null; }

    $json = json_decode($jsonLine, true);
    if (!is_array($json) || ($json['status'] ?? '') !== 'success') {
        $error = is_array($json) ? ($json['message'] ?? 'Lỗi embedding.') : 'JSON không hợp lệ.';
        return null;
    }

    $embedding = $json['embedding'] ?? null;
    if (!is_array($embedding)) { $error = 'Embedding không hợp lệ.'; return null; }

    $embedding = array_map('floatval', $embedding);
    $dim = count($embedding);
    if ($dim < FACE_MIN_EMBED_DIM || $dim > FACE_MAX_EMBED_DIM) { $error = "Kích thước embedding không hợp lệ: $dim."; return null; }

    return $embedding;
}

function create_simple_embedding(string $imageRelativePath): ?array {
    $imageAbs = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imageRelativePath);
    if (!is_file($imageAbs)) {
        return null;
    }

    // Simple embedding: hash file contents and create a 128-dim vector
    $fileHash = hash_file('sha256', $imageAbs);
    if ($fileHash === false) {
        return null;
    }

    // Create a 128-dimensional embedding from the hash
    $embedding = [];
    for ($i = 0; $i < 128; $i++) {
        $byte = hexdec(substr($fileHash, ($i * 2) % strlen($fileHash), 2));
        $embedding[] = ($byte / 255.0) * 2.0 - 1.0; // normalize to [-1, 1]
    }

    return $embedding;
}

function extract_embedding_fallback(string $imageRelativePath): ?array {
    // Try Python script first
    $script = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'face_embedding_server.py';
    if (is_file($script)) {
        $imageAbs = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imageRelativePath);
        $commands = [
            'python ' . escapeshellarg($script) . ' --image ' . escapeshellarg($imageAbs),
            'py -3 ' . escapeshellarg($script) . ' --image ' . escapeshellarg($imageAbs),
            'py ' . escapeshellarg($script) . ' --image ' . escapeshellarg($imageAbs)
        ];

        foreach ($commands as $cmd) {
            $output = @shell_exec($cmd . ' 2>&1');
            if (!is_string($output) || trim($output) === '') {
                continue;
            }
            $json = json_decode(trim($output), true);
            if (!is_array($json)) {
                continue;
            }
            if (($json['status'] ?? '') !== 'success' || !isset($json['embedding']) || !is_array($json['embedding'])) {
                continue;
            }
            $embedding = array_map('floatval', $json['embedding']);
            $dim = count($embedding);
            if ($dim < FACE_MIN_EMBED_DIM || $dim > FACE_MAX_EMBED_DIM) {
                continue;
            }
            return $embedding;
        }
    }

    // Fallback: use simple hash-based embedding
    return create_simple_embedding($imageRelativePath);
}

$userId = current_user_id();
 // Accept either JSON body or form-encoded `faces[]` (base64 data URLs)
 $input = json_decode(file_get_contents('php://input'), true);
 $faces = [];
 if (is_array($input) && isset($input['faces']) && is_array($input['faces'])) {
     $faces = $input['faces'];
 } elseif (isset($_POST['faces']) && is_array($_POST['faces'])) {
     $faces = $_POST['faces'];
 } elseif (isset($_POST['faces']) && is_string($_POST['faces'])) {
     // single value
     $faces = [$_POST['faces']];
 }

if (count($faces) < FACE_MIN_IMAGES) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Can it nhat 5 anh khuon mat de dang ky.']);
    exit;
}

try {
    ensure_face_table($conn);

    $conn->beginTransaction();

    ensure_employee_profile_exists($conn, $userId);

    $userStmt = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
    $userStmt->execute([$userId]);
    if (!$userStmt->fetch(PDO::FETCH_ASSOC)) {
        $conn->rollBack();
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Khong tim thay tai khoan.']);
        exit;
    }

    $existingStmt = $conn->prepare('SELECT sample_images FROM user_face_data WHERE user_id = ? LIMIT 1 FOR UPDATE');
    $existingStmt->execute([$userId]);
    $existingRow = $existingStmt->fetch(PDO::FETCH_ASSOC);

     $encodings = [];
     $images = [];
     $perImage = [];
    $userFolder = 'u' . $userId;
     // Normalize faces: if items are strings (base64 data urls), wrap them
     $normalized = [];
     foreach ($faces as $k => $face) {
         if (is_string($face)) {
             $normalized[] = ['image' => $face];
         } elseif (is_array($face) && (isset($face['image']) || isset($face['snapshot_data_url']))) {
             $normalized[] = $face;
         }
     }

     foreach ($normalized as $idx => $face) {
         $rawImage = trim((string)($face['image'] ?? $face['snapshot_data_url'] ?? ''));
         $info = ['index' => $idx, 'status' => 'error', 'message' => '', 'saved_path' => null];
         if ($rawImage === '') {
             $info['message'] = 'Không có dữ liệu ảnh';
             $perImage[] = $info;
             continue;
         }

         $savedPath = save_watermarked_image($rawImage, $userFolder, 'reg');
         if ($savedPath === null) {
             $info['message'] = 'Lưu ảnh thất bại';
             $perImage[] = $info;
             continue;
         }

         $error = null;
         $embedding = request_embedding_from_service($rawImage, $error);
         // Do NOT fall back to hash embedding — hash can never match MediaPipe recognition.
         // If MediaPipe fails, user must retake the photo.
         if ($embedding === null) {
             $info['message'] = $error ?: 'Không phát hiện khuôn mặt trong ảnh. Hãy chụp lại với ánh sáng tốt hơn.';
             $info['saved_path'] = $savedPath;
             $perImage[] = $info;
             continue;
         }

         $images[] = $savedPath;
         $encodings[] = $embedding;
         $info['status'] = 'success';
         $info['message'] = 'OK';
         $info['saved_path'] = $savedPath;
         $perImage[] = $info;
     }

     if (count($encodings) < FACE_MIN_IMAGES) {
         $conn->rollBack();
         http_response_code(422);
         echo json_encode([
             'status' => 'error',
             'message' => 'Không trích xuất đủ embedding. Một số ảnh cần chụp lại.',
             'required' => FACE_MIN_IMAGES,
             'provided_embeddings' => count($encodings),
             'per_image' => $perImage
         ], JSON_UNESCAPED_UNICODE);
         exit;
     }

    $encJson = json_encode($encodings, JSON_UNESCAPED_UNICODE);
    $imgJson = json_encode($images, JSON_UNESCAPED_UNICODE);

    delete_stored_face_images($existingRow['sample_images'] ?? null);

    $delete = $conn->prepare('DELETE FROM user_face_data WHERE user_id = ?');
    $delete->execute([$userId]);

    $insert = $conn->prepare(
        'INSERT INTO user_face_data (user_id, face_encodings, sample_images) VALUES (?, ?, ?)'
    );
    $insert->execute([$userId, $encJson, $imgJson]);

    $conn->commit();

     echo json_encode([
         'status' => 'success',
         'message' => 'Đăng ký khuôn mặt thành công (embedding xử lý server-side).',
         'face_count' => count($encodings),
         'images_saved' => count($images),
         'per_image' => $perImage
     ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    if (isset($conn) && $conn instanceof PDO && $conn->inTransaction()) {
        $conn->rollBack();
    }
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]);
}
?>