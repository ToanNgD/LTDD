<?php
require __DIR__ . '/config.php';
try {
    $start = $_GET['start_date'] ?? ($_POST['start_date'] ?? null);
    $end = $_GET['end_date'] ?? ($_POST['end_date'] ?? null);
    $menu_search = trim($_GET['menu_search'] ?? ($_POST['menu_search'] ?? ''));
    $meal_type = trim($_GET['meal_type'] ?? ($_POST['meal_type'] ?? ''));
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 0;
    $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;

    if (!$start) $start = date('Y-m-07', strtotime('-1 month'));
    if (!$end) $end = date('Y-m-d');

    $baseWhere = "m.meal_date BETWEEN ? AND ?";
    $params = [$start, $end];

    if (!empty($menu_search)) {
        $baseJoin = "JOIN daily_menu d ON d.menu_date = m.meal_date";
        $baseWhere = "(d.lunch LIKE ? OR d.dinner LIKE ? ) AND m.meal_date BETWEEN ? AND ?";
        array_unshift($params, "%$menu_search%", "%$menu_search%");
        // reorder params to match placeholders
        $params = ["%$menu_search%", "%$menu_search%", $start, $end];
    } else {
        $baseJoin = "";
    }

    if (!empty($meal_type)) {
        $baseWhere .= " AND m.meal_type = ?";
        $params[] = $meal_type;
    }

    $sql = "SELECT m.meal_date, m.meal_type, COUNT(*) AS cnt FROM meals m $baseJoin WHERE $baseWhere GROUP BY m.meal_date, m.meal_type ORDER BY m.meal_date";
    if ($limit>0) {
        $sql .= " LIMIT " . intval($limit) . " OFFSET " . intval($offset);
    }

    $stmt = executeQuery($conn, $sql, $params);
    $rows = $stmt->fetchAll();

    // Summary per meal_type with same filters (no date grouping)
    $summaryParams = [$start, $end];
    $summaryJoin = '';
    $summaryWhere = 'meal_date BETWEEN ? AND ?';
    $summarySql = "SELECT meal_type, COUNT(*) AS cnt FROM meals WHERE $summaryWhere";
    if (!empty($menu_search)) {
        $summaryJoin = ' JOIN daily_menu d ON d.menu_date = meals.meal_date ';
        $summarySql = "SELECT meals.meal_type, COUNT(*) AS cnt FROM meals JOIN daily_menu d ON d.menu_date = meals.meal_date WHERE (d.lunch LIKE ? OR d.dinner LIKE ?) AND meals.meal_date BETWEEN ? AND ?";
        $summaryParams = ["%$menu_search%", "%$menu_search%", $start, $end];
    }
    if (!empty($meal_type)) {
        $summarySql .= " AND meal_type = ?";
        $summaryParams[] = $meal_type;
    }
    $summaryStmt = executeQuery($conn, $summarySql, $summaryParams);
    $summary = $summaryStmt->fetchAll();

    sendResponse('success', 'Meal counts fetched', ['start_date'=>$start,'end_date'=>$end,'data'=>$rows,'summary'=>$summary]);
} catch (Exception $e) {
    sendResponse('error', $e->getMessage());
}
