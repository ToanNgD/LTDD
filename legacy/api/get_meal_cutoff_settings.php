<?php
/**
 * API: Get Meal Cutoff Settings
 * Purpose: Retrieve current cutoff times for meal registration
 * Used by: Frontend to show cutoff warnings to employees
 */

require_once 'config.php';
header("Content-Type: application/json");

$target_date = isset($_GET['target_date']) ? trim($_GET['target_date']) : date('Y-m-d', strtotime('+1 day'));

try {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $target_date)) {
        throw new Exception('Invalid target_date format.');
    }

    $current_time = new DateTime();
    $cutoff_datetime = new DateTime($target_date . ' 08:00:00');
    $minutes_until_cutoff = (int) floor(($cutoff_datetime->getTimestamp() - $current_time->getTimestamp()) / 60);

    echo json_encode([
        "status" => "success",
        "target_date" => $target_date,
        "cutoff_time" => "08:00",
        "cutoff_hour" => 8,
        "cutoff_minute" => 0,
        "description" => "Cutoff at 08:00 on target meal date",
        "minutes_until_cutoff" => max(0, $minutes_until_cutoff),
        "is_closed" => $minutes_until_cutoff <= 0
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Error fetching cutoff settings: " . $e->getMessage()
    ]);
}
?>
