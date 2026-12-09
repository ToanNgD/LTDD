<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$month = isset($_GET['month']) ? trim($_GET['month']) : date('Y-m');
$unit_cost = isset($_GET['unit_cost']) ? floatval($_GET['unit_cost']) : 35000;
if (!preg_match('/^\\d{4}-\\d{2}$/', $month)) {
    echo json_encode(["status" => "error", "message" => "Invalid month format"]);
    exit();
}

$current_start = $month . '-01';
$current_end = date('Y-m-t', strtotime($current_start));
$prev_month = date('Y-m', strtotime($current_start . ' -1 month'));
$prev_start = $prev_month . '-01';
$prev_end = date('Y-m-t', strtotime($prev_start));

try {
    $stmtMeals = $conn->prepare("SELECT COUNT(*) FROM meal_attendance WHERE meal_date BETWEEN ? AND ? AND status IN ('registered','checked_in')");
    $stmtGuest = $conn->prepare("SELECT COALESCE(SUM(quantity),0) FROM guest_bookings WHERE booking_date BETWEEN ? AND ?");

    $stmtMeals->execute([$current_start, $current_end]);
    $cur_emp = intval($stmtMeals->fetchColumn());
    $stmtGuest->execute([$current_start, $current_end]);
    $cur_guest = intval($stmtGuest->fetchColumn());

    $stmtMeals->execute([$prev_start, $prev_end]);
    $prev_emp = intval($stmtMeals->fetchColumn());
    $stmtGuest->execute([$prev_start, $prev_end]);
    $prev_guest = intval($stmtGuest->fetchColumn());

    $cur_total = $cur_emp + $cur_guest;
    $prev_total = $prev_emp + $prev_guest;

    echo json_encode([
        "status" => "success",
        "month" => $month,
        "previous_month" => $prev_month,
        "unit_cost" => $unit_cost,
        "current" => [
            "employee_meals" => $cur_emp,
            "guest_meals" => $cur_guest,
            "total_meals" => $cur_total,
            "estimated_cost" => round($cur_total * $unit_cost, 2)
        ],
        "previous" => [
            "employee_meals" => $prev_emp,
            "guest_meals" => $prev_guest,
            "total_meals" => $prev_total,
            "estimated_cost" => round($prev_total * $unit_cost, 2)
        ]
    ]);
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>