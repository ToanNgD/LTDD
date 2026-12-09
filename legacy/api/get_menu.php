<?php
require_once 'config.php';
header("Content-Type: application/json");

$date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d', strtotime('+1 day'));

try {
    $menu = null;
    $menuStatus = 'none';

    // Employee flow: only approved menu is visible.
    try {
        $stmt = $conn->prepare("SELECT lunch, dinner, approval_status FROM daily_menu 
                               WHERE menu_date = ? AND approval_status = 'approved'
                               ORDER BY id DESC LIMIT 1");
        $stmt->execute([$date]);
        $menu = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($menu) {
            $menuStatus = $menu['approval_status'] ?? 'unknown';
        }
    } catch (PDOException $schemaEx) {
        // Backward compatibility: older schema may not have approval_status.
        $stmt = $conn->prepare("SELECT lunch, dinner FROM daily_menu WHERE menu_date = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$date]);
        $menu = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($menu) {
            $menuStatus = 'approved';
        }
    }

    if ($menu) {
        echo json_encode([
            "status" => "success",
            "data" => [
                "lunch" => $menu['lunch'] ?? '',
                "dinner" => $menu['dinner'] ?? ''
            ],
            "menu_status" => $menuStatus
        ]);
    } else {
        // No menu created by staff yet for this date.
        echo json_encode([
            "status" => "success", 
            "data" => ["lunch" => "", "dinner" => ""],
            "menu_status" => "none",
            "message" => "Menu for this date has not been created"
        ]);
    }
} catch (PDOException $e) {
    echo json_encode(["status" => "error", "message" => "Error fetching menu"]);
}
?>