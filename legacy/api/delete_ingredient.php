<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$input = json_decode(file_get_contents('php://input'), true);
$id = intval($input['id'] ?? 0);

if ($id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'ID không hợp lệ']);
    exit;
}

try {
    $stmt = $conn->prepare("SELECT name FROM ingredients WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $name = $stmt->fetchColumn();

    $stmt = $conn->prepare("DELETE FROM ingredients WHERE id = ?");
    $stmt->execute([$id]);

    if (is_string($name) && $name !== '') {
        $legacy = $conn->prepare("DELETE FROM kitchen_ingredients WHERE name = ?");
        $legacy->execute([$name]);
    }

    echo json_encode(['status' => 'success', 'message' => 'Xóa thành công']);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Lỗi: ' . $e->getMessage()]);
}
?>
