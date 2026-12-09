<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$input = json_decode(file_get_contents('php://input'), true);
$id = intval($input['id'] ?? 0);
$name = trim($input['name'] ?? '');
$unit = trim($input['unit'] ?? '');
$stockQty = floatval($input['stock_qty'] ?? $input['quantity'] ?? 0);
$perMealNorm = floatval($input['per_meal_norm'] ?? $input['norm'] ?? 0);
$lowStockThreshold = floatval($input['low_stock_threshold'] ?? $input['threshold'] ?? 0);
$lastUnitPrice = floatval($input['last_unit_price'] ?? $input['price'] ?? 0);
$category = in_array($input['category'] ?? '', ['dry', 'fresh']) ? $input['category'] : 'dry';
$expiryDate = !empty($input['expiry_date']) ? $input['expiry_date'] : null;

if ($id <= 0 || $name === '' || $unit === '') {
    echo json_encode(['status' => 'error', 'message' => 'Vui lòng điền đầy đủ thông tin']);
    exit;
}

try {
    $stmt = $conn->prepare("SELECT name FROM ingredients WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $oldName = $stmt->fetchColumn();

    $conn->exec("CREATE TABLE IF NOT EXISTS ingredients (
        id INT PRIMARY KEY AUTO_INCREMENT,
        name VARCHAR(120) NOT NULL,
        unit VARCHAR(20) NOT NULL DEFAULT 'kg',
        stock_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
        per_meal_norm DECIMAL(10,4) NOT NULL DEFAULT 0,
        low_stock_threshold DECIMAL(12,2) NOT NULL DEFAULT 0,
        last_unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Migrate db_full_setup.sql column names if needed
    if (!table_column_exists($conn, 'ingredients', 'stock_qty')) {
        $conn->exec("ALTER TABLE ingredients ADD COLUMN stock_qty DECIMAL(12,2) NOT NULL DEFAULT 0");
        if (table_column_exists($conn, 'ingredients', 'quantity_in_stock')) {
            $conn->exec("UPDATE ingredients SET stock_qty = quantity_in_stock");
        }
    }
    if (!table_column_exists($conn, 'ingredients', 'low_stock_threshold')) {
        $conn->exec("ALTER TABLE ingredients ADD COLUMN low_stock_threshold DECIMAL(12,2) NOT NULL DEFAULT 0");
        if (table_column_exists($conn, 'ingredients', 'min_threshold')) {
            $conn->exec("UPDATE ingredients SET low_stock_threshold = min_threshold");
        }
    }
    if (!table_column_exists($conn, 'ingredients', 'per_meal_norm')) {
        $conn->exec("ALTER TABLE ingredients ADD COLUMN per_meal_norm DECIMAL(10,4) NOT NULL DEFAULT 0");
    }
    if (!table_column_exists($conn, 'ingredients', 'is_active')) {
        $conn->exec("ALTER TABLE ingredients ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1");
    }
    if (!table_column_exists($conn, 'ingredients', 'category')) {
        $conn->exec("ALTER TABLE ingredients ADD COLUMN category ENUM('dry','fresh') NOT NULL DEFAULT 'dry'");
    }
    if (!table_column_exists($conn, 'ingredients', 'expiry_date')) {
        $conn->exec("ALTER TABLE ingredients ADD COLUMN expiry_date DATE NULL");
    }

    $stmt = $conn->prepare("UPDATE ingredients
        SET name = ?,
            unit = ?,
            stock_qty = ?,
            per_meal_norm = ?,
            low_stock_threshold = ?,
            last_unit_price = ?,
            category = ?,
            expiry_date = ?,
            is_active = 1
        WHERE id = ?");
    $stmt->execute([$name, $unit, $stockQty, $perMealNorm, $lowStockThreshold, $lastUnitPrice, $category, $expiryDate, $id]);

    if ($stmt->rowCount() === 0 && !$oldName) {
        echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy nguyên liệu để cập nhật']);
        exit;
    }

    if ($oldName) {
        $legacy = $conn->prepare("UPDATE kitchen_ingredients
            SET name = ?,
                unit = ?,
                quantity = ?,
                unit_price = ?
            WHERE name = ?");
        $legacy->execute([$name, $unit, $stockQty, $lastUnitPrice, $oldName]);
    }

    echo json_encode(['status' => 'success', 'message' => 'Cập nhật thành công']);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Lỗi: ' . $e->getMessage()]);
}
?>