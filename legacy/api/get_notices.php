<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['employee', 'kitchen_staff', 'admin']);

// Get user role from session
$role = current_role() ?? 'employee';

try {
    $hasMsg    = table_column_exists($conn, 'notices', 'message');
    $hasTarget = table_column_exists($conn, 'notices', 'target_role');
    $msgExpr   = $hasMsg ? 'message' : 'content AS message';

    if ($role === 'admin' || !$hasTarget) {
        $stmt = $conn->query("SELECT id, title, $msgExpr, created_at FROM notices ORDER BY created_at DESC LIMIT 5");
    } else if ($role === 'kitchen_staff') {
        $stmt = $conn->query("SELECT id, title, $msgExpr, created_at FROM notices WHERE target_role IN ('kitchen_staff', 'all') ORDER BY created_at DESC LIMIT 5");
    } else {
        $stmt = $conn->query("SELECT id, title, $msgExpr, created_at FROM notices WHERE target_role IN ('employee', 'all') ORDER BY created_at DESC LIMIT 5");
    }

    $notices = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(["status" => "success", "data" => $notices]);
} catch (PDOException $e) {
    echo json_encode(["status" => "error", "data" => [], "message" => $e->getMessage()]);
}
?>