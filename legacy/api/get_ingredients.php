<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

try {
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

    // Migrate db_full_setup.sql column names to API column names if needed
    $hasStockQty = table_column_exists($conn, 'ingredients', 'stock_qty');
    if (!$hasStockQty) {
        // Table was created by db_full_setup.sql with different column names
        // Add the canonical columns the API uses (keep originals for compatibility)
        if (table_column_exists($conn, 'ingredients', 'quantity_in_stock')) {
            $conn->exec("ALTER TABLE ingredients ADD COLUMN stock_qty DECIMAL(12,2) NOT NULL DEFAULT 0");
            $conn->exec("UPDATE ingredients SET stock_qty = quantity_in_stock");
        } else {
            $conn->exec("ALTER TABLE ingredients ADD COLUMN stock_qty DECIMAL(12,2) NOT NULL DEFAULT 0");
        }
    }
    $hasThreshold = table_column_exists($conn, 'ingredients', 'low_stock_threshold');
    if (!$hasThreshold) {
        if (table_column_exists($conn, 'ingredients', 'min_threshold')) {
            $conn->exec("ALTER TABLE ingredients ADD COLUMN low_stock_threshold DECIMAL(12,2) NOT NULL DEFAULT 0");
            $conn->exec("UPDATE ingredients SET low_stock_threshold = min_threshold");
        } else {
            $conn->exec("ALTER TABLE ingredients ADD COLUMN low_stock_threshold DECIMAL(12,2) NOT NULL DEFAULT 0");
        }
    }
    if (!table_column_exists($conn, 'ingredients', 'per_meal_norm')) {
        $conn->exec("ALTER TABLE ingredients ADD COLUMN per_meal_norm DECIMAL(10,4) NOT NULL DEFAULT 0");
    }
    if (!table_column_exists($conn, 'ingredients', 'is_active')) {
        $conn->exec("ALTER TABLE ingredients ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1");
    }

    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $status = isset($_GET['status']) ? trim($_GET['status']) : 'all';
    $page = max(1, intval($_GET['page'] ?? 1));
    $limit = max(5, min(50, intval($_GET['limit'] ?? 10)));
    $offset = ($page - 1) * $limit;

    // Alias fields for compatibility and add stock status
    $mealDate = isset($_GET['meal_date']) ? trim($_GET['meal_date']) : date('Y-m-d', strtotime('+1 day'));
    $stmtMeal = $conn->prepare("SELECT COUNT(*) FROM meal_attendance WHERE meal_date = ? AND status IN ('registered','checked_in')");
    $stmtMeal->execute([$mealDate]);
    $mealCount = intval($stmtMeal->fetchColumn());

    $where = ["is_active = 1"];
    $params = [];
    if ($search !== '') {
        $where[] = "name LIKE ?";
        $params[] = '%' . $search . '%';
    }

    $statusExpr = "CASE 
            WHEN stock_qty <= low_stock_threshold THEN 'low'
            WHEN stock_qty <= (low_stock_threshold * 1.5) THEN 'warning'
            ELSE 'ok'
        END";
    if (in_array($status, ['low', 'warning', 'ok'], true)) {
        $where[] = $statusExpr . " = ?";
        $params[] = $status;
    }

    $whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

    $countStmt = $conn->prepare("SELECT COUNT(*) FROM ingredients" . $whereSql);
    $countStmt->execute($params);
    $total = intval($countStmt->fetchColumn());

    // Ensure category and expiry_date columns exist
    if (!table_column_exists($conn, 'ingredients', 'category')) {
        $conn->exec("ALTER TABLE ingredients ADD COLUMN category ENUM('dry','fresh') NOT NULL DEFAULT 'dry'");
    }
    if (!table_column_exists($conn, 'ingredients', 'expiry_date')) {
        $conn->exec("ALTER TABLE ingredients ADD COLUMN expiry_date DATE NULL");
    }

    $stmt = $conn->prepare("SELECT
        id,
        name,
        unit,
        stock_qty as quantity_in_stock,
        per_meal_norm,
        low_stock_threshold as min_threshold,
        last_unit_price,
        category,
        expiry_date,
        is_active,
        $statusExpr as stock_status
    FROM ingredients" . $whereSql . " ORDER BY stock_qty ASC, name ASC LIMIT ? OFFSET ?");
    foreach ($params as $index => $value) {
        $stmt->bindValue($index + 1, $value);
    }
    $stmt->bindValue(count($params) + 1, $limit, PDO::PARAM_INT);
    $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // For legacy compatibility, also add quantity, unit, type, price, date fields
    foreach ($rows as &$r) {
        $r['quantity'] = $r['quantity_in_stock'];
        $r['type'] = 'ingredient';
        $r['price'] = floatval($r['last_unit_price'] ?? 0);
        $r['date'] = date('Y-m-d');
        
        $need = round(floatval($r['per_meal_norm']) * $mealCount, 2);
        $r['need_today'] = $need;
        $r['shortage'] = max(0, $need - floatval($r['quantity_in_stock']));
        $r['is_low_stock'] = (floatval($r['quantity_in_stock']) <= floatval($r['min_threshold'])) ? 1 : 0;
    }

    echo json_encode([
        "status" => "success",
        "meal_count" => $mealCount,
        "data" => $rows,
        "pagination" => [
            "page" => $page,
            "limit" => $limit,
            "total" => $total,
            "total_pages" => max(1, (int)ceil($total / $limit))
        ]
    ]);
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>