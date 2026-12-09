<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$date      = $input['date']      ?? date('Y-m-d');
$meal_type = $input['meal_type'] ?? 'all'; // 'lunch', 'dinner', 'all'

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['status' => 'error', 'message' => 'Ngày không hợp lệ.']);
    exit;
}

// Only allow marking no-show for today or past dates
if ($date > date('Y-m-d')) {
    echo json_encode(['status' => 'error', 'message' => 'Chỉ được đánh no-show cho ngày hôm nay hoặc quá khứ.']);
    exit;
}

if (!in_array($meal_type, ['lunch', 'dinner', 'all'], true)) {
    $meal_type = 'all';
}

try {
    // Count how many will be marked
    $cntSql = "SELECT COUNT(*) FROM meal_attendance WHERE meal_date = ? AND status = 'registered'";
    $cntParams = [$date];
    if ($meal_type !== 'all') {
        $cntSql .= " AND (meal_type = ? OR meal_type = 'both')";
        $cntParams[] = $meal_type;
    }
    $cntStmt = $conn->prepare($cntSql);
    $cntStmt->execute($cntParams);
    $count = (int)$cntStmt->fetchColumn();

    if ($count === 0) {
        echo json_encode(['status' => 'success', 'message' => 'Không có ai cần đánh no-show.', 'count' => 0]);
        exit;
    }

    // Mark all 'registered' as 'no_show'
    $updSql = "UPDATE meal_attendance SET status = 'no_show', is_active = 0 WHERE meal_date = ? AND status = 'registered'";
    $updParams = [$date];
    if ($meal_type !== 'all') {
        $updSql .= " AND (meal_type = ? OR meal_type = 'both')";
        $updParams[] = $meal_type;
    }
    $updStmt = $conn->prepare($updSql);
    $updStmt->execute($updParams);
    $affected = $updStmt->rowCount();

    echo json_encode([
        'status'  => 'success',
        'message' => "Đã đánh no-show $affected nhân viên chưa check-in.",
        'count'   => $affected
    ]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
