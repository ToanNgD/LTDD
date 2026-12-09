<?php
/**
 * Get Enhanced Menu with Nutrition & Images
 * Returns meal details including calories, protein, and images
 */
require_once 'config.php';
header("Content-Type: application/json");

$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d', strtotime('+1 day'));
$view = isset($_GET['view']) ? trim($_GET['view']) : 'approved'; // 'approved' or 'all'

try {
    $approvalFilter = ($view === 'approved') 
        ? "AND approval_status = 'approved'" 
        : "";

    $stmt = $conn->prepare("
        SELECT 
            id,
            menu_date,
            lunch,
            lunch_image_url,
            lunch_calories,
            lunch_protein_g,
            lunch_carbs_g,
            lunch_fat_g,
            dinner,
            dinner_image_url,
            dinner_calories,
            dinner_protein_g,
            dinner_carbs_g,
            dinner_fat_g,
            approval_status
        FROM daily_menu
        WHERE menu_date = ?
        $approvalFilter
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->execute([$date]);
    $menu = $stmt->fetch(PDO::FETCH_ASSOC);

    $history = [];
    if ($menu && isset($menu['id'])) {
        $historyStmt = $conn->prepare("
            SELECT action, action_by, action_at, comments, u.full_name
            FROM menu_approval_logs l
            LEFT JOIN users u ON l.action_by = u.id
            WHERE l.menu_id = ?
            ORDER BY l.action_at DESC
        ");
        $historyStmt->execute([$menu['id']]);
        $history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($menu) {
        // Format response
        echo json_encode([
            "status" => "success",
            "menu_id" => intval($menu['id']),
            "menu_date" => $menu['menu_date'],
            "approval_status" => $menu['approval_status'],
            "history" => $history,
            "lunch" => [
                "name" => $menu['lunch'] ?? '',
                "image_url" => $menu['lunch_image_url'] ?? '',
                "nutrition" => [
                    "calories" => intval($menu['lunch_calories'] ?? 0),
                    "protein_g" => floatval($menu['lunch_protein_g'] ?? 0),
                    "carbs_g" => floatval($menu['lunch_carbs_g'] ?? 0),
                    "fat_g" => floatval($menu['lunch_fat_g'] ?? 0)
                ]
            ],
            "dinner" => [
                "name" => $menu['dinner'] ?? '',
                "image_url" => $menu['dinner_image_url'] ?? '',
                "nutrition" => [
                    "calories" => intval($menu['dinner_calories'] ?? 0),
                    "protein_g" => floatval($menu['dinner_protein_g'] ?? 0),
                    "carbs_g" => floatval($menu['dinner_carbs_g'] ?? 0),
                    "fat_g" => floatval($menu['dinner_fat_g'] ?? 0)
                ]
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "success",
            "menu_date" => $date,
            "lunch" => ["name" => "", "nutrition" => ["calories" => 0]],
            "dinner" => ["name" => "", "nutrition" => ["calories" => 0]],
            "message" => "No menu created for this date"
        ]);
    }
} catch (PDOException $e) {
    echo json_encode(["status" => "error", "message" => "Error fetching menu"]);
}
?>
