<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$data = json_decode(file_get_contents('php://input'), true);
$name = trim($data['name'] ?? '');
$unit = trim($data['unit'] ?? '');
$stockQty = floatval($data['stock_qty'] ?? $data['quantity'] ?? 0);
$perMealNorm = floatval($data['per_meal_norm'] ?? $data['norm'] ?? 0);
$lowStockThreshold = floatval($data['low_stock_threshold'] ?? $data['threshold'] ?? 0);
$lastUnitPrice = floatval($data['last_unit_price'] ?? $data['price'] ?? 0);
$date = $data['date'] ?? date('Y-m-d');
$type = trim($data['type'] ?? 'ingredient');
$category = in_array($data['category'] ?? '', ['dry', 'fresh']) ? $data['category'] : 'dry';
$expiryDate = !empty($data['expiry_date']) ? $data['expiry_date'] : null;

if (!$name || !$unit) {
    echo json_encode(['status' => 'error', 'message' => 'Vui lòng điền đầy đủ thông tin']);
    exit;
}

try {
    $conn->exec("CREATE TABLE IF NOT EXISTS kitchen_ingredients (
        id INT PRIMARY KEY AUTO_INCREMENT,
        name VARCHAR(120) NOT NULL,
        type VARCHAR(50) NOT NULL DEFAULT 'ingredient',
        unit VARCHAR(20) NOT NULL DEFAULT 'kg',
        quantity DECIMAL(12,2) NOT NULL DEFAULT 0,
        unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        date_added DATE NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Bảng mới để quản lý tồn kho hiện tại
    $conn->exec("CREATE TABLE IF NOT EXISTS ingredients (
        id INT PRIMARY KEY AUTO_INCREMENT,
        name VARCHAR(120) NOT NULL,
        unit VARCHAR(20) NOT NULL DEFAULT 'kg',
        stock_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
        per_meal_norm DECIMAL(10,4) NOT NULL DEFAULT 0,
        low_stock_threshold DECIMAL(12,2) NOT NULL DEFAULT 0,
        last_unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
        category ENUM('dry','fresh') NOT NULL DEFAULT 'dry',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Migrate column names from db_full_setup.sql schema if needed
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

    $stmtLegacy = $conn->prepare("INSERT INTO kitchen_ingredients (name, type, unit, quantity, unit_price, date_added) VALUES (?, ?, ?, ?, ?, ?)");
    $stmtLegacy->execute([$name, $type ?: 'ingredient', $unit, $stockQty, $lastUnitPrice, $date]);

    $stmt = $conn->prepare("INSERT INTO ingredients (name, unit, stock_qty, per_meal_norm, low_stock_threshold, last_unit_price, category, expiry_date, is_active)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE
            unit = VALUES(unit),
            stock_qty = VALUES(stock_qty),
            per_meal_norm = VALUES(per_meal_norm),
            low_stock_threshold = VALUES(low_stock_threshold),
            last_unit_price = VALUES(last_unit_price),
            category = VALUES(category),
            expiry_date = VALUES(expiry_date),
            is_active = 1");
    $stmt->execute([$name, $unit, $stockQty, $perMealNorm, $lowStockThreshold, $lastUnitPrice, $category, $expiryDate]);

    echo json_encode(['status' => 'success', 'message' => 'Thêm thành công']);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Lỗi: ' . $e->getMessage()]);
}
?>
