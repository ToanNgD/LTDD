<?php
require __DIR__ . '/config.php';
try {
    $start = $_GET['start_date'] ?? ($_POST['start_date'] ?? null);
    $end = $_GET['end_date'] ?? ($_POST['end_date'] ?? null);
    if (!$start) $start = date('Y-m-01');
    if (!$end) $end = date('Y-m-d');

    $sql = "SELECT s.id, s.company_name, COUNT(po.id) AS orders_count, COALESCE(SUM(po.total_cost),0) AS total_spent
            FROM suppliers s
            LEFT JOIN purchase_orders po ON po.supplier_id = s.id AND po.order_date BETWEEN ? AND ?
            GROUP BY s.id, s.company_name
            ORDER BY total_spent DESC";

    $stmt = executeQuery($conn, $sql, [$start, $end]);
    $rows = $stmt->fetchAll();

    sendResponse('success', 'Suppliers report fetched', ['start_date'=>$start,'end_date'=>$end,'data'=>$rows]);
} catch (Exception $e) {
    sendResponse('error', $e->getMessage());
}
