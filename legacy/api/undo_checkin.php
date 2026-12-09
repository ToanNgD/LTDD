<?php
require_once 'config.php';
require_once 'auth.php';
require_role(['kitchen_staff', 'admin']);

$input = json_decode(file_get_contents('php://input'), true);
$attendance_id = intval($input['attendance_id'] ?? 0);

if (!$attendance_id) {
    echo json_encode(['status' => 'error', 'message' => 'ID không hợp lệ']);
    exit;
}

try {
    $stmt = $conn->prepare("UPDATE meal_attendance SET status = 'registered', check_in_time = NULL WHERE id = ? AND status = 'checked_in'");
    $stmt->execute([$attendance_id]);
    if ($stmt->rowCount() === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy bản ghi hoặc đã được hoàn tác']);
    } else {
        echo json_encode(['status' => 'success']);
    }
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
