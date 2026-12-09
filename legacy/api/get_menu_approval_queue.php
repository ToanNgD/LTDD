<?php
/**
 * API: Get Menu Approval Queue
 * Trả về danh sách thực đơn kèm deadline, is_expired, admin_note, phút còn lại.
 * filter: pending | approved | rejected | expired | all
 */

require_once 'config.php';
require_once 'auth.php';
require_once 'menu_approval_helpers.php';

require_role(['kitchen_staff', 'admin']);

$filter  = isset($_GET['filter']) ? trim($_GET['filter']) : 'pending';
$sort_by = isset($_GET['sort'])   ? trim($_GET['sort'])   : 'menu_date';

try {
    ensureMenuApprovalColumns($conn);

    $where = '';
    if ($filter === 'pending')  $where = "WHERE dm.approval_status = 'pending_approval' AND dm.is_expired = 0";
    elseif ($filter === 'approved') $where = "WHERE dm.approval_status = 'approved'";
    elseif ($filter === 'rejected') $where = "WHERE dm.approval_status = 'rejected'";
    elseif ($filter === 'expired')  $where = "WHERE dm.is_expired = 1";

    $order = ($sort_by === 'submitted_at') ? 'dm.submitted_at DESC' : 'dm.menu_date DESC';

    $sql = "SELECT dm.id, dm.menu_date, dm.lunch, dm.dinner,
                   dm.approval_status, dm.submitted_at, dm.approved_at,
                   dm.approval_deadline, dm.is_expired, dm.admin_note,
                   dm.rejection_reason,
                   COALESCE(s1.full_name, u1.name) AS submitted_by_name,
                   COALESCE(s2.full_name, u2.name) AS approved_by_name,
                   COUNT(ma.id)  AS registered_count
            FROM daily_menu dm
            LEFT JOIN users u1  ON dm.submitted_by = u1.id
            LEFT JOIN students s1 ON s1.user_id = dm.submitted_by
            LEFT JOIN users u2  ON dm.approved_by  = u2.id
            LEFT JOIN students s2 ON s2.user_id = dm.approved_by
            LEFT JOIN meal_attendance ma ON dm.menu_date = ma.meal_date AND ma.status = 'registered'
            $where
            GROUP BY dm.id
            ORDER BY $order";

    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $menus = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $now = new DateTime();
    foreach ($menus as &$m) {
        if ($m['approval_deadline']) {
            $dl = new DateTime($m['approval_deadline']);
            $secs = $dl->getTimestamp() - $now->getTimestamp();
            $m['deadline_display']  = $dl->format('H:i d/m/Y');
            $m['minutes_remaining'] = max(0, (int)($secs / 60));
            $m['deadline_passed']   = $secs <= 0;
            $m['warn_soon']         = ($secs > 0 && $secs <= APPROVAL_WARN_HOURS * 3600);
        } else {
            $m['deadline_display']  = null;
            $m['minutes_remaining'] = null;
            $m['deadline_passed']   = false;
            $m['warn_soon']         = false;
        }
    }
    unset($m);

    echo json_encode([
        "status" => "success",
        "filter" => $filter,
        "count"  => count($menus),
        "data"   => $menus,
    ]);

} catch (PDOException $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
