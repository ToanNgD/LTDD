<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$menuDate = $_GET['menu_date'] ?? '';
$mealType = $_GET['meal_type'] ?? null;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $menuDate)) {
    echo json_encode(['status' => 'error', 'message' => 'Ngày thực đơn không hợp lệ']);
    exit;
}

$hasMealType = in_array($mealType, ['breakfast', 'lunch', 'dinner'], true);

try {
    $conn->exec("CREATE TABLE IF NOT EXISTS ingredient_recipes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        menu_date DATE NOT NULL,
        meal_type ENUM('breakfast','lunch','dinner') NOT NULL,
        ingredient_id INT NOT NULL,
        quantity_needed DECIMAL(12,4) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_recipe (menu_date, meal_type, ingredient_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $sql = "SELECT ir.menu_date, ir.meal_type, ir.ingredient_id, ir.quantity_needed,
                   i.name, i.unit, i.stock_qty, i.low_stock_threshold
            FROM ingredient_recipes ir
            LEFT JOIN ingredients i ON i.id = ir.ingredient_id
            WHERE ir.menu_date = ?";
    $params = [$menuDate];

    if ($hasMealType) {
        $sql .= ' AND ir.meal_type = ?';
        $params[] = $mealType;
    }

    $sql .= ' ORDER BY ir.meal_type, i.name';

    // Expand ENUM to include breakfast if not already done
    try {
        $conn->exec("ALTER TABLE ingredient_recipes MODIFY COLUMN meal_type ENUM('breakfast','lunch','dinner') NOT NULL");
    } catch (PDOException $ignore) {}

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['status' => 'success', 'data' => $rows]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Lỗi: ' . $e->getMessage()]);
}
?>
