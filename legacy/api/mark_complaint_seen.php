<?php
require_once 'config.php';
require_once 'auth.php';
require_role(['employee']);

$userId = current_user_id();
try {
    $conn->prepare(
        "UPDATE meal_complaints SET response_seen = 1
         WHERE user_id = ? AND response_seen = 0"
    )->execute([$userId]);
    echo json_encode(['status' => 'success']);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
