<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['admin']);

$user_id = intval($_POST['user_id'] ?? 0);
$role    = $_POST['role'] ?? '';
$email   = trim($_POST['email'] ?? '');

// Fields
$full_name         = trim($_POST['full_name'] ?? '');
$phone             = trim($_POST['phone'] ?? '');
$hall_name         = trim($_POST['hall_name'] ?? '');
$dob               = ($_POST['dob'] ?? '') ?: null;
$blood_group       = $_POST['blood_group'] ?? '';
$gender            = $_POST['gender'] ?? '';
$father_name       = trim($_POST['father_name'] ?? '');
$mother_name       = trim($_POST['mother_name'] ?? '');
$present_address   = trim($_POST['present_address'] ?? '');
$permanent_address = trim($_POST['permanent_address'] ?? '');
$nid               = trim($_POST['nid'] ?? '');

if (!$user_id) {
    echo json_encode(["status" => "error", "message" => "Missing user_id"]);
    exit;
}

// Handle photo upload
$photo_path = null;
if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
    $file     = $_FILES['photo'];
    $maxBytes = 5 * 1024 * 1024;
    $allowed  = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    if ($file['size'] > $maxBytes) {
        echo json_encode(["status" => "error", "message" => "Ảnh quá lớn, tối đa 5MB."]);
        exit;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowed)) {
        echo json_encode(["status" => "error", "message" => "Định dạng ảnh không hợp lệ (JPG/PNG/WEBP/GIF)."]);
        exit;
    }

    $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'user_' . $user_id . '_' . time() . '.' . $ext;
    $dest     = dirname(__DIR__) . '/uploads/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        echo json_encode(["status" => "error", "message" => "Không thể lưu ảnh."]);
        exit;
    }

    $photo_path = 'uploads/' . $filename;
}

try {
    $conn->beginTransaction();

    $stmt = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
    $stmt->execute([$email, $user_id]);

    if ($role === 'student' || $role === 'employee') {
        $student_id_no   = trim($_POST['student_id_no'] ?? '');
        $registration_no = trim($_POST['registration_no'] ?? '');
        $department      = trim($_POST['department'] ?? '');

        if ($photo_path !== null) {
            $sql = "UPDATE students SET
                full_name=?, phone=?, hall_name=?, dob=?, blood_group=?, gender=?,
                father_name=?, mother_name=?, present_address=?, permanent_address=?, nid_no=?,
                student_id_no=?, registration_no=?, department=?, photo_path=?
                WHERE user_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([
                $full_name, $phone, $hall_name, $dob, $blood_group, $gender,
                $father_name, $mother_name, $present_address, $permanent_address, $nid,
                $student_id_no, $registration_no, $department, $photo_path,
                $user_id
            ]);
        } else {
            $sql = "UPDATE students SET
                full_name=?, phone=?, hall_name=?, dob=?, blood_group=?, gender=?,
                father_name=?, mother_name=?, present_address=?, permanent_address=?, nid_no=?,
                student_id_no=?, registration_no=?, department=?
                WHERE user_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([
                $full_name, $phone, $hall_name, $dob, $blood_group, $gender,
                $father_name, $mother_name, $present_address, $permanent_address, $nid,
                $student_id_no, $registration_no, $department,
                $user_id
            ]);
        }

    } else {
        if ($photo_path !== null) {
            $sql = "UPDATE kitchen_staff SET
                full_name=?, phone=?, hall_name=?, dob=?, blood_group=?, gender=?,
                father_name=?, mother_name=?, present_address=?, permanent_address=?, nid_number=?,
                photo_path=?
                WHERE user_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([
                $full_name, $phone, $hall_name, $dob, $blood_group, $gender,
                $father_name, $mother_name, $present_address, $permanent_address, $nid,
                $photo_path,
                $user_id
            ]);
        } else {
            $sql = "UPDATE kitchen_staff SET
                full_name=?, phone=?, hall_name=?, dob=?, blood_group=?, gender=?,
                father_name=?, mother_name=?, present_address=?, permanent_address=?, nid_number=?
                WHERE user_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([
                $full_name, $phone, $hall_name, $dob, $blood_group, $gender,
                $father_name, $mother_name, $present_address, $permanent_address, $nid,
                $user_id
            ]);
        }
    }

    $conn->commit();
    echo json_encode(["status" => "success", "message" => "Cập nhật thành công!"]);

} catch (Exception $e) {
    $conn->rollBack();
    echo json_encode(["status" => "error", "message" => "Cập nhật thất bại: " . $e->getMessage()]);
}
?>
