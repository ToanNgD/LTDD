<?php
// API: Lấy danh sách đơn đặt hàng từ các nhà cung cấp
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

try {
    // Tạo bảng nếu chưa tồn tại
    $conn->exec("CREATE TABLE IF NOT EXISTS ingredient_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ingredient_name VARCHAR(150) NOT NULL,
        supplier_id INT,
        quantity_ordered DECIMAL(10,2) NOT NULL,
        unit VARCHAR(30),
        unit_price DECIMAL(10,2),
        total_cost DECIMAL(15,2),
        order_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        expected_date DATE,
        received_date DATE,
        status ENUM('pending','received','cancelled') DEFAULT 'pending',
        notes TEXT,
        created_by INT,
        FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Lấy tham số lọc
    $status = isset($_GET['status']) ? $_GET['status'] : null;
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $page = max(1, intval($_GET['page'] ?? 1));
    $limit = max(5, min(50, intval($_GET['limit'] ?? 10)));
    $offset = ($page - 1) * $limit;
    
    $where = [];
    $params = [];
    if ($status && $status !== 'all') {
        $where[] = "io.status = ?";
        $params[] = $status;
    }
    if ($search !== '') {
        $where[] = "(io.ingredient_name LIKE ? OR s.company_name LIKE ?)";
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }

    $whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

    $countStmt = $conn->prepare("SELECT COUNT(*)
            FROM ingredient_orders io
            LEFT JOIN suppliers s ON io.supplier_id = s.id" . $whereSql);
    $countStmt->execute($params);
    $total = intval($countStmt->fetchColumn());

    $sql = "SELECT io.*, s.company_name as supplier_name
            FROM ingredient_orders io
            LEFT JOIN suppliers s ON io.supplier_id = s.id";

    $stmt = $conn->prepare($sql . $whereSql . " ORDER BY io.order_date DESC LIMIT ? OFFSET ?");
    foreach ($params as $index => $value) {
        $stmt->bindValue($index + 1, $value);
    }
    $stmt->bindValue(count($params) + 1, $limit, PDO::PARAM_INT);
    $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        "status" => "success",
        "data" => $orders,
        "count" => count($orders),
        "pagination" => [
            "page" => $page,
            "limit" => $limit,
            "total" => $total,
            "total_pages" => max(1, (int)ceil($total / $limit))
        ]
    ]);
    
} catch (PDOException $e) {
    echo json_encode(["status" => "error", "message" => "Lỗi cơ sở dữ liệu: " . $e->getMessage()]);
}
?>
