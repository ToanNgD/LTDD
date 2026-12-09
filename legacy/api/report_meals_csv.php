<?php
require __DIR__ . '/config.php';
try {
    $start = $_GET['start_date'] ?? ($_POST['start_date'] ?? date('Y-m-d', strtotime('-30 days')));
    $end = $_GET['end_date'] ?? ($_POST['end_date'] ?? date('Y-m-d'));
    $menu_search = trim($_GET['menu_search'] ?? ($_POST['menu_search'] ?? ''));

    if (!empty($menu_search)) {
        $sql = "SELECT m.meal_date, m.meal_type, COUNT(*) AS cnt
                FROM meals m
                JOIN daily_menu d ON d.menu_date = m.meal_date
                WHERE (d.lunch LIKE ? OR d.dinner LIKE ?) AND m.meal_date BETWEEN ? AND ?
                GROUP BY m.meal_date, m.meal_type ORDER BY m.meal_date";
        $params = ["%$menu_search%","%$menu_search%",$start,$end];
    } else {
        $sql = "SELECT meal_date, meal_type, COUNT(*) AS cnt FROM meals WHERE meal_date BETWEEN ? AND ? GROUP BY meal_date, meal_type ORDER BY meal_date";
        $params = [$start,$end];
    }

    $stmt = executeQuery($conn, $sql, $params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="meals_report.csv"');
    $out = fopen('php://output','w'); fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, ['meal_date','meal_type','count']);
    while ($r = $stmt->fetch()) fputcsv($out, [$r['meal_date'],$r['meal_type'],$r['cnt']]);
    fclose($out); exit();
} catch (Exception $e) {
    sendResponse('error', $e->getMessage());
}
