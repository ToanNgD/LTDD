<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$input = json_decode(file_get_contents('php://input'), true);
$date = isset($input['date']) ? $input['date'] : date('Y-m-d', strtotime('+1 day'));
$filter = isset($input['filter']) ? $input['filter'] : 'all'; // 'all', 'on', 'off'
$meal_type = isset($input['meal_type']) ? trim($input['meal_type']) : 'all'; // 'all', 'lunch', 'dinner'

if (!in_array($meal_type, ['all', 'lunch', 'dinner'], true)) {
    $meal_type = 'all';
}

try {
    $sql = "SELECT s.full_name, s.student_id_no, s.department, s.user_id,
            COALESCE(ma.is_active, 0) as status,
            COALESCE(ma.meal_type, 'lunch') as meal_type,
            CASE WHEN ma.id IS NULL THEN 'not_registered' ELSE COALESCE(ma.status, 'registered') END as attendance_status
            FROM students s
            JOIN users u ON s.user_id = u.id
            LEFT JOIN meal_attendance ma ON s.user_id = ma.user_id AND ma.meal_date = ?
            WHERE u.is_approved = 1
            ORDER BY status DESC, s.student_id_no ASC";

    $params = [$date];
    if ($meal_type !== 'all') {
        $sql = str_replace(
            "LEFT JOIN meal_attendance ma ON s.user_id = ma.user_id AND ma.meal_date = ?",
            "LEFT JOIN meal_attendance ma ON s.user_id = ma.user_id AND ma.meal_date = ? AND (ma.meal_type = ? OR ma.meal_type = 'both')",
            $sql
        );
        $params[] = $meal_type;
    }

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $all_students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $on_count = 0;
    $off_count = 0;
    $filtered_list = [];

    foreach ($all_students as $student) {
        if ($student['status'] == 1) {
            $on_count++;
        } else {
            $off_count++;
        }

        if ($filter === 'all') {
            $filtered_list[] = $student;
        } elseif ($filter === 'on' && $student['status'] == 1) {
            $filtered_list[] = $student;
        } elseif ($filter === 'off' && $student['status'] == 0) {
            $filtered_list[] = $student;
        }
    }

    // Re-count on_count using status column for accuracy
    try {
        $cntSql = "SELECT
            COUNT(CASE WHEN status IN ('registered','checked_in','no_show') THEN 1 END) as total,
            COUNT(CASE WHEN status = 'checked_in' THEN 1 END) as checked,
            COUNT(CASE WHEN status = 'registered' THEN 1 END) as pending,
            COUNT(CASE WHEN status = 'no_show' THEN 1 END) as noshow
            FROM meal_attendance WHERE meal_date = ? AND is_active IS NOT NULL";
        $cntParams = [$date];
        if ($meal_type !== 'all') {
            $cntSql .= " AND (meal_type = ? OR meal_type = 'both')";
            $cntParams[] = $meal_type;
        }
        $cntStmt = $conn->prepare($cntSql);
        $cntStmt->execute($cntParams);
        $cntRow = $cntStmt->fetch(PDO::FETCH_ASSOC);
        if ($cntRow) {
            $on_count      = (int)$cntRow['total'];
            $accurate_checked = (int)$cntRow['checked'];
            $accurate_pending = (int)$cntRow['pending'];
            $accurate_noshow  = (int)$cntRow['noshow'];
        }
    } catch (Exception $ignored) {}

    // Detect whether check_in_time column exists in meal_attendance
    $hasCheckInTime = false;
    try {
        $conn->query("SELECT check_in_time FROM meal_attendance LIMIT 0");
        $hasCheckInTime = true;
    } catch (PDOException $e) {}

    // Add check_in_time column if missing (so future check-ins can store it)
    if (!$hasCheckInTime) {
        try {
            $conn->exec("ALTER TABLE meal_attendance ADD COLUMN check_in_time DATETIME NULL");
            $hasCheckInTime = true;
        } catch (PDOException $e) {}
    }

    $checkInTimeSel = $hasCheckInTime ? 'ma.check_in_time,' : "NULL AS check_in_time,";

    $checkin_params = [$date];
    if ($meal_type !== 'all') {
        $checkin_stmt = $conn->prepare("SELECT
                ma.id AS attendance_id, ma.status, ma.is_active, ma.meal_type, $checkInTimeSel
                s.full_name, s.student_id_no, s.department
            FROM meal_attendance ma
            JOIN students s ON ma.user_id = s.user_id
            WHERE ma.meal_date = ? AND (ma.meal_type = ? OR ma.meal_type = 'both')");
        $checkin_params[] = $meal_type;
    } else {
        $checkin_stmt = $conn->prepare("SELECT
                ma.id AS attendance_id, ma.status, ma.is_active, ma.meal_type, $checkInTimeSel
                s.full_name, s.student_id_no, s.department
            FROM meal_attendance ma
            JOIN students s ON ma.user_id = s.user_id
            WHERE ma.meal_date = ?");
    }
    $checkin_stmt->execute($checkin_params);
    $checkin_all = $checkin_stmt->fetchAll(PDO::FETCH_ASSOC);

    $checkin_count = 0;
    $surge_count = 0;
    $noshow_count = 0;
    $pending_count = 0;
    $checked_in_list = [];
    foreach ($checkin_all as $row) {
        if ($row['status'] === 'checked_in') {
            $checkin_count++;
            if (($row['is_active'] ?? 1) == 0) $surge_count++;
            $rawTime = $row['check_in_time'] ?? null;
            if ($rawTime && strlen($rawTime) <= 8) {
                $rawTime = $date . ' ' . $rawTime;
            }
            $checked_in_list[] = [
                'attendance_id' => $row['attendance_id'],
                'full_name'     => $row['full_name'],
                'student_id_no' => $row['student_id_no'],
                'department'    => $row['department'],
                'meal_type'     => $row['meal_type'] ?? 'lunch',
                'check_in_time' => $rawTime
            ];
        } elseif ($row['status'] === 'no_show') {
            $noshow_count++;
        } elseif ($row['status'] === 'registered') {
            $pending_count++;
        }
    }

    // Use accurate counts from the dedicated query if available
    if (isset($accurate_checked, $accurate_noshow, $accurate_pending)) {
        $checkin_count  = $accurate_checked;
        $noshow_count   = $accurate_noshow;
        $pending_count  = $accurate_pending;
    }

    echo json_encode([
        "status" => "success",
        "date" => $date,
        "on_count" => $on_count,
        "off_count" => $off_count,
        "checked_count" => $checkin_count,
        "checkin_count" => $checkin_count,
        "pending_count" => $pending_count,
        "surge_count" => $surge_count,
        "noshow_count" => $noshow_count,
        "meal_type" => $meal_type,
        "list" => $filtered_list,
        "checked_in_list" => $checked_in_list
    ]);

} catch (PDOException $e) { 
    echo json_encode(["status" => "error", "message" => $e->getMessage()]); 
}
?>