<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['employee', 'admin']);

header('Content-Type: application/json; charset=utf-8');

$user_id = current_user_id();

// Get filter parameters from query string
$dateFrom = isset($_GET['date_from']) && !empty($_GET['date_from']) ? trim($_GET['date_from']) : null;
$dateTo = isset($_GET['date_to']) && !empty($_GET['date_to']) ? trim($_GET['date_to']) : null;
$mealType = isset($_GET['meal_type']) && !empty($_GET['meal_type']) ? trim($_GET['meal_type']) : null;
$statusFilter = isset($_GET['status']) && !empty($_GET['status']) ? trim($_GET['status']) : null;

try {
    // Build dynamic WHERE clause
    $whereConditions = ['user_id = ?'];
    $params = [$user_id];

    // Add date range filters
    if ($dateFrom && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $whereConditions[] = 'meal_date >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $whereConditions[] = 'meal_date <= ?';
        $params[] = $dateTo;
    }

    // Add meal type filter
    if ($mealType && in_array($mealType, ['lunch', 'dinner'], true)) {
        $whereConditions[] = 'meal_type = ?';
        $params[] = $mealType;
    }

    // Add status filter (use the 'status' column if available, fallback to is_active)
    if ($statusFilter) {
        $validStatuses = ['registered', 'cancelled', 'checked_in', 'no_show'];
        if (in_array($statusFilter, $validStatuses, true)) {
            // Check status column first, then fallback to is_active for 'registered' status
            if ($statusFilter === 'registered') {
                $whereConditions[] = "(status = 'registered' OR (status IS NULL AND is_active = 1))";
            } else {
                $whereConditions[] = "status = ?";
                $params[] = $statusFilter;
            }
        }
    }

    $whereClause = implode(' AND ', $whereConditions);

    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $limit = isset($_GET['limit']) ? max(1, min(100, (int)$_GET['limit'])) : 20;
    $offset = ($page - 1) * $limit;

    $countSql = "SELECT COUNT(*) FROM meal_attendance WHERE $whereClause";
    $countStmt = $conn->prepare($countSql);
    $countStmt->execute($params);
    $totalRows = (int)$countStmt->fetchColumn();
    $totalPages = $totalRows > 0 ? (int)ceil($totalRows / $limit) : 1;

    // Query with meal_type included and pagination
    $sql = "SELECT meal_date, is_active, status, registration_time, cancel_time, check_in_time, 
                   COALESCE(meal_type, 'lunch') as meal_type
            FROM meal_attendance
            WHERE $whereClause
            ORDER BY meal_date DESC
            LIMIT ? OFFSET ?";

    $stmt = $conn->prepare($sql);
    foreach ($params as $index => $value) {
        $stmt->bindValue($index + 1, $value);
    }
    $stmt->bindValue(count($params) + 1, $limit, PDO::PARAM_INT);
    $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Post-process to determine final status based on latest action
    foreach ($rows as &$row) {
        $row['final_status'] = determineFinalStatus($row);
    }

    echo json_encode([
        "status" => "success",
        "data" => $rows
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

/**
 * Determine the final status based on the latest action
 * If cancelled later, show cancelled
 * If cancelled then re-registered, show registered with latest time
 */
function determineFinalStatus($row) {
    $status = $row['status'] ?? null;
    $isActive = (int)($row['is_active'] ?? 0);
    
    // Use status column if available (priority)
    if ($status) {
        return $status;
    }
    
    // Fallback to is_active column
    if ($isActive == 1) {
        return 'registered';
    }
    
    return 'cancelled';
}
?>