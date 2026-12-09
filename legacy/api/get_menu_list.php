<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$status = isset($_GET['status']) ? trim($_GET['status']) : 'all';
$valid = ['all', 'draft', 'pending_approval', 'approved', 'rejected'];
if (!in_array($status, $valid, true)) {
    $status = 'all';
}

$role = current_role();

$shift = isset($_GET['shift']) ? trim($_GET['shift']) : 'all';
$validShift = ['all', 'breakfast', 'lunch', 'dinner'];
if (!in_array($shift, $validShift, true)) {
    $shift = 'all';
}

$fromDate = isset($_GET['from']) ? trim($_GET['from']) : '';
$toDate = isset($_GET['to']) ? trim($_GET['to']) : '';

try {
    $whereParts = [];
    $params = [];
    if ($status !== 'all') {
        // Admin cannot request drafts directly
        if ($role === 'admin' && $status === 'draft') {
            echo json_encode(['status' => 'success', 'data' => []]);
            exit;
        }
        $whereParts[] = 'dm.approval_status = ?';
        $params[] = $status;
    } elseif ($role === 'admin') {
        // Admin sees all except draft
        $whereParts[] = "dm.approval_status != 'draft'";
    }
    if ($shift !== 'all') {
        if ($shift === 'breakfast') {
            $whereParts[] = "COALESCE(dm.breakfast, '') <> ''";
        } else if ($shift === 'lunch') {
            $whereParts[] = "COALESCE(dm.lunch, '') <> ''";
        } else if ($shift === 'dinner') {
            $whereParts[] = "COALESCE(dm.dinner, '') <> ''";
        }
    }
    if ($fromDate !== '') {
        $whereParts[] = 'dm.menu_date >= ?';
        $params[] = $fromDate;
    }
    if ($toDate !== '') {
        $whereParts[] = 'dm.menu_date <= ?';
        $params[] = $toDate;
    }

    $where = '';
    if (count($whereParts) > 0) {
        $where = 'WHERE ' . implode(' AND ', $whereParts);
    }

    // Detect optional columns (schema may vary)
    $hasId         = table_column_exists($conn, 'daily_menu', 'id');
    $hasBreakfast  = table_column_exists($conn, 'daily_menu', 'breakfast');
    $hasNotes      = table_column_exists($conn, 'daily_menu', 'kitchen_notes');
    $hasWorkflow   = table_column_exists($conn, 'daily_menu', 'submitted_by');

    $idSel        = $hasId ? 'dm.id,' : "0 AS id,";
    $breakfastSel = $hasBreakfast ? 'dm.breakfast,' : "'' AS breakfast,";
    $notesSel     = $hasNotes     ? 'dm.kitchen_notes,' : "'' AS kitchen_notes,";
    $wfSel        = $hasWorkflow
        ? "dm.submitted_at, dm.approved_at, dm.rejection_reason,"
        : "NULL AS submitted_at, NULL AS approved_at, NULL AS rejection_reason,";
    $wfJoin       = $hasWorkflow
        ? "LEFT JOIN users u1 ON u1.id = dm.submitted_by LEFT JOIN students s1 ON s1.user_id = dm.submitted_by LEFT JOIN users u2 ON u2.id = dm.approved_by LEFT JOIN students s2 ON s2.user_id = dm.approved_by"
        : "";
    $wfNameSel    = $hasWorkflow
        ? "COALESCE(s1.full_name, u1.name) AS submitted_by_name, COALESCE(s2.full_name, u2.name) AS approved_by_name,"
        : "NULL AS submitted_by_name, NULL AS approved_by_name,";

    $hasExpired   = table_column_exists($conn, 'daily_menu', 'is_expired');
    $expiredSel   = $hasExpired
        ? "dm.is_expired, dm.approval_deadline, dm.admin_note,"
        : "0 AS is_expired, NULL AS approval_deadline, NULL AS admin_note,";

    $sql = "SELECT $idSel dm.menu_date, $breakfastSel dm.lunch, dm.dinner, $notesSel
                   dm.approval_status, $wfSel
                   $wfNameSel
                   $expiredSel
                   dm.created_at
            FROM daily_menu dm
            $wfJoin
            $where
            ORDER BY dm.menu_date DESC
            LIMIT 200";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Check if CSV export is requested
    $format = isset($_GET['format']) ? trim($_GET['format']) : 'json';
    
    if ($format === 'csv') {
        // Generate CSV
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="menu_report_' . date('Y-m-d_H-i-s') . '.csv"');
        
        // CSV headers
        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
        
        if (count($rows) > 0) {
            $headers = array_keys($rows[0]);
            fputcsv($output, $headers, ',', '"');
            
            foreach ($rows as $row) {
                fputcsv($output, $row, ',', '"');
            }
        }
        
        fclose($output);
        exit;
    }
    
    // Default: JSON response
    echo json_encode(["status" => "success", "data" => $rows]);
} catch (Exception $e) {
    if (isset($_GET['format']) && $_GET['format'] === 'csv') {
        header('Content-Type: text/plain');
        echo "Lỗi: " . $e->getMessage();
    } else {
        echo json_encode(["status" => "error", "message" => $e->getMessage()]);
    }
}
?>