<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$data = json_decode(file_get_contents('php://input'), true);
$orderId = intval($data['order_id'] ?? 0);

if (!$orderId) {
    echo json_encode(['status' => 'error', 'message' => 'ID đơn hàng bắt buộc']);
    exit;
}

try {
    $checkStmt = $conn->prepare("SELECT id, status FROM ingredient_orders WHERE id = ?");
    $checkStmt->execute([$orderId]);
    $order = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy đơn hàng']);
        exit;
    }
    if (in_array($order['status'], ['received', 'cancelled'])) {
        echo json_encode(['status' => 'error', 'message' => 'Không thể hủy đơn đã nhận hoặc đã hủy']);
        exit;
    }

    $stmt = $conn->prepare("UPDATE ingredient_orders SET status = 'cancelled' WHERE id = ?");
    $stmt->execute([$orderId]);

    echo json_encode(['status' => 'success', 'message' => 'Đã hủy đơn hàng thành công']);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Lỗi: ' . $e->getMessage()]);
}
?>
