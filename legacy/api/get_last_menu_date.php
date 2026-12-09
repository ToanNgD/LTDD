<?php
require_once 'config.php';
require_once 'auth.php';

// No role check needed for this, it's informational

try {
    $stmt = $conn->query("SELECT MAX(menu_date) as last_date FROM daily_menu");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    $last_date = $result['last_date'];

    echo json_encode(['status' => 'success', 'last_date' => $last_date]);

} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Database error.']);
}
