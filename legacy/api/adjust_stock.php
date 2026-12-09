<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$data = json_decode(file_get_contents('php://input'), true);
$ingredientId = intval($data['ingredient_id'] ?? 0);
$qty = floatval($data['qty'] ?? 0);
$type = $data['type'] ?? 'in'; // 'in' = nhập kho, 'out' = xuất kho
$note = trim($data['note'] ?? '');
$date = $data['date'] ?? date('Y-m-d');

if (!$ingredientId || $qty <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Vui lòng chọn nguyên liệu và nhập số lượng hợp lệ']);
    exit;
}
if (!in_array($type, ['in', 'out'])) {
    echo json_encode(['status' => 'error', 'message' => 'Loại điều chỉnh không hợp lệ']);
    exit;
}

try {
    $conn->exec("CREATE TABLE IF NOT EXISTS stock_adjustments (
        id INT PRIMARY KEY AUTO_INCREMENT,
        ingredient_id INT NOT NULL,
        type ENUM('in','out') NOT NULL,
        qty DECIMAL(12,2) NOT NULL,
        note TEXT,
        date DATE NOT NULL,
        created_by INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $checkStmt = $conn->prepare("SELECT id, stock_qty FROM ingredients WHERE id = ?");
    $checkStmt->execute([$ingredientId]);
    $ingr = $checkStmt->fetch(PDO::FETCH_ASSOC);
    if (!$ingr) {
        echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy nguyên liệu']);
        exit;
    }

    if ($type === 'out' && floatval($ingr['stock_qty']) < $qty) {
        echo json_encode(['status' => 'error', 'message' => 'Số lượng xuất kho vượt quá tồn kho hiện tại (' . $ingr['stock_qty'] . ')']);
        exit;
    }

    $operator = $type === 'in' ? '+' : '-';
    $updateStmt = $conn->prepare("UPDATE ingredients SET stock_qty = stock_qty $operator ? WHERE id = ?");
    $updateStmt->execute([$qty, $ingredientId]);

    $logStmt = $conn->prepare("INSERT INTO stock_adjustments (ingredient_id, type, qty, note, date, created_by) VALUES (?, ?, ?, ?, ?, ?)");
    $logStmt->execute([$ingredientId, $type, $qty, $note ?: null, $date, current_user_id()]);

    $action = $type === 'in' ? 'Nhập kho' : 'Xuất kho';
    echo json_encode(['status' => 'success', 'message' => "$action thành công. Đã cập nhật tồn kho."]);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Lỗi: ' . $e->getMessage()]);
}
?>
