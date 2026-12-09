<?php
/**
 * API: Get Menu Notifications
 * GET  /api/get_menu_notifications.php          — lấy thông báo chưa đọc
 * POST /api/get_menu_notifications.php?mark_read=1&id=X — đánh dấu đã đọc
 * POST /api/get_menu_notifications.php?mark_all_read=1  — đánh dấu tất cả đã đọc
 */

header('Content-Type: application/json; charset=utf-8');
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$userId = current_user_id();
$role   = current_role();

// ── Đánh dấu đã đọc ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];

    if (!empty($input['mark_all_read'])) {
        $conn->prepare(
            "UPDATE menu_notifications
             SET is_read = 1
             WHERE is_read = 0
               AND (recipient_id = ? OR (recipient_id IS NULL AND recipient_role IN (?, 'all')))"
        )->execute([$userId, $role]);
        echo json_encode(["status" => "success", "message" => "Đã đánh dấu tất cả đã đọc."]);
        exit();
    }

    $notifId = intval($input['id'] ?? 0);
    if ($notifId > 0) {
        $conn->prepare(
            "UPDATE menu_notifications SET is_read = 1
             WHERE id = ?
               AND (recipient_id = ? OR (recipient_id IS NULL AND recipient_role IN (?, 'all')))"
        )->execute([$notifId, $userId, $role]);
        echo json_encode(["status" => "success"]);
        exit();
    }

    echo json_encode(["status" => "error", "message" => "Thiếu id."]);
    exit();
}

// ── Lấy thông báo ─────────────────────────────────────────────────────────
try {
    $unreadOnly = isset($_GET['unread']) && $_GET['unread'] === '1';
    $limit      = min(50, max(1, intval($_GET['limit'] ?? 20)));

    $where = "(recipient_id = ? OR (recipient_id IS NULL AND recipient_role IN (?, 'all')))";
    $params = [$userId, $role];

    if ($unreadOnly) {
        $where .= " AND is_read = 0";
    }

    $stmt = $conn->prepare(
        "SELECT id, notif_type, title, message, menu_date, menu_id, is_read, created_at
         FROM menu_notifications
         WHERE $where
         ORDER BY created_at DESC
         LIMIT $limit"
    );
    $stmt->execute($params);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Đếm chưa đọc
    $cntStmt = $conn->prepare(
        "SELECT COUNT(*) FROM menu_notifications
         WHERE (recipient_id = ? OR (recipient_id IS NULL AND recipient_role IN (?, 'all')))
           AND is_read = 0"
    );
    $cntStmt->execute([$userId, $role]);
    $unreadCount = intval($cntStmt->fetchColumn());

    echo json_encode([
        "status"       => "success",
        "unread_count" => $unreadCount,
        "data"         => $items,
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
