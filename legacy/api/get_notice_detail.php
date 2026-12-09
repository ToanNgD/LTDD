<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['employee', 'kitchen_staff', 'admin']);

$id   = intval($_GET['id']   ?? 0);
$type = trim($_GET['type']   ?? 'notice');

if ($id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid ID']);
    exit;
}

try {
    if ($type === 'system') {
        $stmt = $conn->prepare("SELECT id, title, message, created_at FROM system_notifications WHERE id = ? LIMIT 1");
    } else {
        $stmt = $conn->prepare("SELECT id, title, message, created_at FROM notices WHERE id = ? LIMIT 1");
    }
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy thông báo']);
        exit;
    }

    echo json_encode(['status' => 'success', 'data' => $row]);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Lỗi hệ thống']);
}
?>
