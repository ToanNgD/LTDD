<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
start_session_if_needed();
require_role(['kitchen_staff', 'admin']);
try {
    $start = $_GET['start_date'] ?? ($_POST['start_date'] ?? null);
    $end = $_GET['end_date'] ?? ($_POST['end_date'] ?? null);
    if (!$start) $start = date('Y-m-01');
    if (!$end) $end = date('Y-m-d');

    $sql = "SELECT i.id, i.name, i.unit, COALESCE(SUM(ir.quantity_needed),0) AS total_needed, COALESCE(i.last_unit_price,0) AS last_unit_price
            FROM ingredients i
            LEFT JOIN ingredient_recipes ir ON ir.ingredient_id = i.id AND ir.menu_date BETWEEN ? AND ?
            GROUP BY i.id, i.name, i.unit, i.last_unit_price
            ORDER BY total_needed DESC";

    $stmt = executeQuery($conn, $sql, [$start, $end]);
    $rows = $stmt->fetchAll();

    $total_cost = 0.0;
    foreach ($rows as &$r) {
        $r['total_needed'] = (float)$r['total_needed'];
        $r['last_unit_price'] = (float)$r['last_unit_price'];
        $r['estimated_cost'] = $r['total_needed'] * $r['last_unit_price'];
        $total_cost += $r['estimated_cost'];
    }

    sendResponse('success', 'Ingredient consumption fetched', ['start_date'=>$start, 'end_date'=>$end, 'total_cost'=>$total_cost, 'data'=>$rows]);
} catch (Exception $e) {
    sendResponse('error', $e->getMessage());
}
