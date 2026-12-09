<?php
require_once 'config.php';
require_once 'auth.php';
start_session_if_needed();
require_role(['kitchen_staff', 'admin']);

$today = date('Y-m-d');
$shift = isset($_GET['shift']) ? trim($_GET['shift']) : 'all';

try {
    $shiftCondition = '';
    $params = [$today];

    if ($shift !== 'all') {
        $shiftCondition = "AND (ma.meal_type = ? OR ma.meal_type = 'both')";
        $params[] = $shift;
    }

    $stmt = $conn->prepare("
        SELECT
            s.full_name,
            s.student_id_no,
            s.department,
            ma.check_in_time,
            ma.meal_type,
            ma.status
        FROM meal_attendance ma
        JOIN students s ON s.user_id = ma.user_id
        WHERE ma.meal_date = ?
          AND ma.status = 'checked_in'
          $shiftCondition
        ORDER BY ma.check_in_time ASC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'status'  => 'success',
        'date'    => $today,
        'shift'   => $shift,
        'count'   => count($rows),
        'checkins' => $rows
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
