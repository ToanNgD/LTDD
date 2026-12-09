<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['admin']);

$input = json_decode(file_get_contents('php://input'), true);
$student_id_no = isset($input['student_id']) ? trim($input['student_id']) : '';
$action = strtoupper($input['action'] ?? '');
$date = (isset($input['date']) && !empty(trim($input['date'])))
    ? trim($input['date'])
    : date('Y-m-d', strtotime('+1 day'));

try {
    $conn->beginTransaction();

    // Get user_id from student_id_no
    $stmt = $conn->prepare("SELECT user_id FROM students WHERE student_id_no = ? FOR UPDATE");
    $stmt->execute([$student_id_no]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        throw new Exception("Không tìm thấy nhân viên với mã: $student_id_no");
    }

    $uid = $student['user_id'];

    // Get employee name for display
    $nameStmt = $conn->prepare("SELECT full_name FROM students WHERE user_id = ?");
    $nameStmt->execute([$uid]);
    $empName = $nameStmt->fetchColumn() ?: $student_id_no;

    // Check current meal registration status
    $stmt = $conn->prepare("SELECT is_active, status FROM meal_attendance WHERE user_id = ? AND meal_date = ?");
    $stmt->execute([$uid, $date]);
    $existingRow = $stmt->fetch(PDO::FETCH_ASSOC);

    $current_status = $existingRow ? intval($existingRow['is_active']) : 0;
    $current_label  = $existingRow ? ($existingRow['status'] ?? 'chưa đăng ký') : 'chưa đăng ký';
    $target_status  = ($action === 'ON') ? 1 : 0;
    $dateFmt        = date('d/m/Y', strtotime($date));

    if ($current_status == $target_status) {
        $conn->rollBack();
        $stateLabel = $action === 'ON' ? 'đã bật' : 'đã tắt';
        echo json_encode(["status" => "success", "message" => "$empName — Suất ăn ngày $dateFmt $stateLabel rồi (trạng thái: $current_label)."]);
        exit();
    }

    if ($action === 'ON') {
        $sql = "INSERT INTO meal_attendance (user_id, meal_date, is_active, status, registration_time)
                VALUES (?, ?, 1, 'registered', NOW())
                ON DUPLICATE KEY UPDATE is_active = 1, status = 'registered'";
        $conn->prepare($sql)->execute([$uid, $date]);
    } else {
        $sql = "INSERT INTO meal_attendance (user_id, meal_date, is_active, status, cancel_time)
                VALUES (?, ?, 0, 'cancelled', NOW())
                ON DUPLICATE KEY UPDATE is_active = 0, status = 'cancelled'";
        $conn->prepare($sql)->execute([$uid, $date]);
    }

    $conn->commit();
    $actionLabel = $action === 'ON' ? 'bật suất ăn' : 'tắt suất ăn';
    echo json_encode(["status" => "success", "message" => "Đã $actionLabel cho $empName ngày $dateFmt."]);

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>