<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$data = json_decode(file_get_contents('php://input'), true);
$id = intval($data['id'] ?? 0);

if (!$id) {
    echo json_encode(['status' => 'error', 'message' => 'ID đơn hàng bắt buộc']);
    exit;
}

$ingredientName = trim($data['ingredient_name'] ?? '');
$supplierId = intval($data['supplier_id'] ?? 0);
$qty = floatval($data['quantity_ordered'] ?? 0);
$unit = trim($data['unit'] ?? '');
$unitPrice = floatval($data['unit_price'] ?? 0);
$expectedDate = $data['expected_date'] ?? null;
$notes = trim($data['notes'] ?? '');

if (!$ingredientName || !$supplierId || !$qty || !$unit) {
    echo json_encode(['status' => 'error', 'message' => 'Vui lòng điền đầy đủ thông tin bắt buộc']);
    exit;
}

try {
    $checkStmt = $conn->prepare("SELECT id, status FROM ingredient_orders WHERE id = ?");
    $checkStmt->execute([$id]);
    $order = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy đơn hàng']);
        exit;
    }
    if (in_array($order['status'], ['received', 'cancelled'])) {
        echo json_encode(['status' => 'error', 'message' => 'Không thể sửa đơn đã nhận hoặc đã hủy']);
        exit;
    }

    $totalCost = $unitPrice * $qty;
    $stmt = $conn->prepare("UPDATE ingredient_orders SET
        ingredient_name = ?, supplier_id = ?, quantity_ordered = ?,
        unit = ?, unit_price = ?, total_cost = ?,
        expected_date = ?, notes = ?
        WHERE id = ?");
    $stmt->execute([
        $ingredientName, $supplierId, $qty, $unit,
        $unitPrice, $totalCost,
        $expectedDate ?: null, $notes ?: null,
        $id
    ]);

    echo json_encode(['status' => 'success', 'message' => 'Đã cập nhật đơn hàng thành công']);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Lỗi: ' . $e->getMessage()]);
}
?>
