<?php
/**
 * Get Menu History for Duplicate Detection
 * Shows what meals were served in last N days and N months
 */
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$type = isset($_GET['type']) ? trim($_GET['type']) : 'recent'; // 'recent' (30 days) or 'month' (this month)
$month = isset($_GET['month']) ? trim($_GET['month']) : date('Y-m');

try {
    if ($type === 'recent') {
        // Last 30 days history
        $stmt = $conn->prepare("
            SELECT 
                menu_date,
                shift,
                meal_name,
                COUNT(*) as times_served
            FROM menu_history
            WHERE menu_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            GROUP BY DATE(menu_date), shift, meal_name
            ORDER BY menu_date DESC
        ");
        $stmt->execute();
        $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Group by meal name for easier checking
        $byMeal = [];
        foreach ($history as $h) {
            $key = strtolower(trim($h['meal_name']));
            if (!isset($byMeal[$key])) {
                $byMeal[$key] = [];
            }
            $byMeal[$key][] = $h;
        }

        echo json_encode([
            "status" => "success",
            "period" => "last_30_days",
            "total_entries" => count($history),
            "grouped_by_meal" => $byMeal,
            "all_history" => $history
        ]);

    } else if ($type === 'month') {
        // This month's history
        $monthStart = $month . '-01';
        $monthEnd = date('Y-m-t', strtotime($monthStart));

        $stmt = $conn->prepare("
            SELECT 
                menu_date,
                shift,
                meal_name,
                COUNT(*) as times_served
            FROM menu_history
            WHERE menu_date BETWEEN ? AND ?
            GROUP BY DATE(menu_date), shift, meal_name
            ORDER BY menu_date DESC
        ");
        $stmt->execute([$monthStart, $monthEnd]);
        $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Find most repeated meals
        $mealCounts = [];
        foreach ($history as $h) {
            $key = strtolower(trim($h['meal_name']));
            if (!isset($mealCounts[$key])) {
                $mealCounts[$key] = 0;
            }
            $mealCounts[$key]++;
        }
        arsort($mealCounts);
        $topRepeated = array_slice($mealCounts, 0, 10, true);

        echo json_encode([
            "status" => "success",
            "period" => $month,
            "total_entries" => count($history),
            "total_unique_meals" => count($mealCounts),
            "most_repeated" => $topRepeated,
            "all_history" => array_slice($history, 0, 50) // Limit to last 50 entries
        ]);

    } else {
        // Search for specific meal
        $searchMeal = isset($_GET['search']) ? trim($_GET['search']) : '';
        if (!$searchMeal) {
            echo json_encode(["status" => "error", "message" => "Vui lòng cung cấp meal name"]);
            exit();
        }

        $stmt = $conn->prepare("
            SELECT 
                menu_date,
                shift
            FROM menu_history
            WHERE LOWER(meal_name) LIKE ? AND menu_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
            ORDER BY menu_date DESC
            LIMIT 20
        ");
        $stmt->execute(['%' . $searchMeal . '%']);
        $occurrences = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            "status" => "success",
            "search_term" => $searchMeal,
            "occurrences_90_days" => count($occurrences),
            "dates_served" => $occurrences
        ]);
    }

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
