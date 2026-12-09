<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
start_session_if_needed();
require_role(['kitchen_staff', 'admin']);
try {
    $start = $_GET['start_date'] ?? ($_POST['start_date'] ?? date('Y-m-01'));
    $end = $_GET['end_date'] ?? ($_POST['end_date'] ?? date('Y-m-d'));

    $sql = "SELECT i.id, i.name, i.unit, COALESCE(SUM(ir.quantity_needed),0) AS total_needed, COALESCE(i.last_unit_price,0) AS last_unit_price
            FROM ingredients i
            LEFT JOIN ingredient_recipes ir ON ir.ingredient_id = i.id AND ir.menu_date BETWEEN ? AND ?
            GROUP BY i.id, i.name, i.unit, i.last_unit_price
            ORDER BY total_needed DESC";

    $stmt = executeQuery($conn, $sql, [$start, $end]);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ingredients_report.csv"');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF"); // BOM for excel
    fputcsv($output, ['id','name','unit','total_needed','last_unit_price','estimated_cost']);
    while ($r = $stmt->fetch()) {
        $estimated = ((float)$r['total_needed'])*((float)$r['last_unit_price']);
        fputcsv($output, [$r['id'],$r['name'],$r['unit'],$r['total_needed'],$r['last_unit_price'],$estimated]);
    }
    fclose($output);
    exit();
} catch (Exception $e) {
    sendResponse('error', $e->getMessage());
}
