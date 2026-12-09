<?php
require_once 'config.php';
require_once 'auth.php';
try {
    $total_money = 0;

    $stmt = $conn->query("SELECT COUNT(*) FROM users WHERE role IN ('employee','student') AND is_approved=1 AND is_blocked=0");
    $total_students = $stmt->fetchColumn();

    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $stmt = $conn->prepare("SELECT COUNT(*) FROM meal_attendance WHERE meal_date = ? AND is_active = 1");
    $stmt->execute([$tomorrow]);
    $student_meals = $stmt->fetchColumn();

    try {
        $stmt = $conn->prepare("SELECT SUM(quantity) FROM guest_bookings WHERE booking_date = ?");
        $stmt->execute([$tomorrow]);
        $guest_meals = $stmt->fetchColumn() ?: 0;
    } catch (PDOException $e) { $guest_meals = 0; }

    $stmt = $conn->query("SELECT COUNT(*) FROM users WHERE is_blocked=1");
    $blocked_users = (int)$stmt->fetchColumn();

    $pending_menus = 0;
    try {
        $stmt = $conn->query("SELECT COUNT(*) FROM daily_menu WHERE approval_status='pending_approval'");
        $pending_menus = (int)$stmt->fetchColumn();
    } catch (PDOException $e) {}

    echo json_encode([
        "status"         => "success",
        "total_money"    => $total_money,
        "total_students" => $total_students,
        "meals_tomorrow" => $student_meals + $guest_meals,
        "blocked_users"  => $blocked_users,
        "pending_menus"  => $pending_menus
    ]);
} catch (PDOException $e) { echo json_encode(["status" => "error", "message" => $e->getMessage()]); }
?>