<?php
require __DIR__ . '/config.php';
try {
    $start = $_GET['start_date'] ?? ($_POST['start_date'] ?? date('Y-m-01'));
    $end = $_GET['end_date'] ?? ($_POST['end_date'] ?? date('Y-m-d'));

    $sql = "SELECT s.id, s.company_name, COUNT(po.id) AS orders_count, COALESCE(SUM(po.total_cost),0) AS total_spent
            FROM suppliers s
            LEFT JOIN purchase_orders po ON po.supplier_id = s.id AND po.order_date BETWEEN ? AND ?
            GROUP BY s.id, s.company_name
            ORDER BY total_spent DESC";

    $stmt = executeQuery($conn, $sql, [$start, $end]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="suppliers_report.csv"');
    $out = fopen('php://output','w'); fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, ['supplier_id','company_name','orders_count','total_spent']);
    while ($r = $stmt->fetch()) fputcsv($out, [$r['id'],$r['company_name'],$r['orders_count'],$r['total_spent']]);
    fclose($out); exit();
} catch (Exception $e) {
    sendResponse('error', $e->getMessage());
}
