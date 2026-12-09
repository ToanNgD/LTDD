<?php
require_once 'config.php';
require_once 'auth.php';
require_role(['employee', 'admin']);

$month = isset($_GET['month']) ? $_GET['month'] : date('Y-m'); 
$start_date = "$month-01";
$end_date = date("Y-m-t", strtotime($start_date));

try {
    $hasStatusColumn = true;
    $hasMealTypeColumn = true;
    try {
        $conn->query("SELECT status FROM meal_attendance LIMIT 1");
    } catch (Exception $schemaEx) {
        $hasStatusColumn = false;
    }

    try {
        $conn->query("SELECT meal_type FROM meal_attendance LIMIT 1");
    } catch (Exception $schemaEx) {
        $hasMealTypeColumn = false;
    }

    if ($hasStatusColumn) {
        if ($hasMealTypeColumn) {
            $stmt = $conn->prepare("SELECT meal_date, is_active, status, meal_type FROM meal_attendance WHERE user_id = ? AND meal_date BETWEEN ? AND ?");
        } else {
            $stmt = $conn->prepare("SELECT meal_date, is_active, status FROM meal_attendance WHERE user_id = ? AND meal_date BETWEEN ? AND ?");
        }
    } else {
        if ($hasMealTypeColumn) {
            $stmt = $conn->prepare("SELECT meal_date, is_active, meal_type FROM meal_attendance WHERE user_id = ? AND meal_date BETWEEN ? AND ?");
        } else {
            $stmt = $conn->prepare("SELECT meal_date, is_active FROM meal_attendance WHERE user_id = ? AND meal_date BETWEEN ? AND ?");
        }
    }
    $stmt->execute([current_user_id(), $start_date, $end_date]);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $calendar = [];
    $details = [];
    foreach ($data as $row) {
        $calendar[$row['meal_date']] = $row['is_active'];
        $mealType = $hasMealTypeColumn ? (($row['meal_type'] ?? '') ?: 'lunch') : 'lunch';
        $details[$row['meal_date']] = [
            'is_active' => intval($row['is_active']),
            'status' => $hasStatusColumn
                ? (($row['status'] ?? '') ?: (intval($row['is_active']) === 1 ? 'registered' : 'cancelled'))
                : (intval($row['is_active']) === 1 ? 'registered' : 'cancelled'),
            'meal_type' => $mealType
        ];
    }
    echo json_encode(["status" => "success", "data" => $calendar, "details" => $details]);
} catch (Exception $e) { echo json_encode(["status" => "error"]); }
?>