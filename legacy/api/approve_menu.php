<?php
/**
 * API: Approve Menu
 * - Admin duyệt thực đơn (chỉ khi chưa hết hạn)
 * - Gửi thông báo ngay đến nhân viên bếp
 * - Nếu đã hết hạn: chỉ cho phép ghi admin_note
 */

require_once 'config.php';
require_once 'auth.php';
require_once 'menu_approval_helpers.php';

require_role(['admin']);

$input    = json_decode(file_get_contents('php://input'), true);
$menuId   = isset($input['menu_id'])   ? intval($input['menu_id'])   : 0;
$comments = isset($input['comments'])  ? trim($input['comments'])    : '';
// Chỉ ghi chú cho thực đơn hết hạn (không duyệt)
$noteOnly = isset($input['note_only']) ? (bool)$input['note_only']   : false;

if ($menuId <= 0) {
    echo json_encode(["status" => "error", "message" => "Menu ID is required."]);
    exit();
}

try {
    ensureMenuApprovalColumns($conn);
    $conn->beginTransaction();

    $stmt = $conn->prepare(
        "SELECT dm.id, dm.menu_date, dm.lunch, dm.dinner,
                dm.approval_status, dm.approval_deadline, dm.is_expired,
                dm.submitted_by,
                COALESCE(s.full_name, u.name) AS submitter_name
         FROM daily_menu dm
         LEFT JOIN users u ON u.id = dm.submitted_by
         LEFT JOIN students s ON s.user_id = dm.submitted_by
         WHERE dm.id = ?"
    );
    $stmt->execute([$menuId]);
    $menu = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$menu) throw new Exception("Không tìm thấy thực đơn.");

    $menuDate    = $menu['menu_date'];
    $menuDateFmt = date('d/m/Y', strtotime($menuDate));
    $now         = new DateTime();
    $expired     = false;

    // Xác định hết hạn: dựa vào cột is_expired hoặc tính lại
    if ($menu['approval_deadline']) {
        $deadlineDT = new DateTime($menu['approval_deadline']);
        $expired    = ($deadlineDT <= $now) || intval($menu['is_expired']) === 1;
    }

    // ── Chế độ GHI CHÚ (note_only hoặc đã hết hạn) ──────────────────
    if ($noteOnly || $expired) {
        if (empty($comments)) {
            echo json_encode([
                "status"  => "error",
                "message" => "Vui lòng nhập ghi chú cho thực đơn đã hết hạn duyệt."
            ]);
            exit();
        }

        $stmt = $conn->prepare(
            "UPDATE daily_menu SET admin_note = ?, is_expired = 1 WHERE id = ?"
        );
        $stmt->execute([$comments, $menuId]);

        $stmt = $conn->prepare(
            "INSERT INTO menu_approval_logs (menu_id, menu_date, action, action_by, comments)
             VALUES (?, ?, 'admin_note', ?, ?)"
        );
        $stmt->execute([$menuId, $menuDate, current_user_id(), $comments]);

        $conn->commit();
        echo json_encode([
            "status"  => "success",
            "action"  => "noted",
            "message" => "Đã lưu ghi chú cho thực đơn ngày $menuDateFmt.",
        ]);
        exit();
    }

    // ── Duyệt thực đơn ────────────────────────────────────────────────
    if ($menu['approval_status'] === 'approved') {
        throw new Exception("Thực đơn ngày $menuDateFmt đã được duyệt trước đó.");
    }
    if (!in_array($menu['approval_status'], ['pending_approval', 'rejected'])) {
        throw new Exception("Chỉ có thể duyệt thực đơn đang chờ hoặc bị từ chối.");
    }

    $stmt = $conn->prepare(
        "UPDATE daily_menu
         SET approval_status = 'approved',
             approved_by     = ?,
             approved_at     = NOW(),
             is_expired      = 0
         WHERE id = ?"
    );
    $stmt->execute([current_user_id(), $menuId]);

    $stmt = $conn->prepare(
        "INSERT INTO menu_approval_logs (menu_id, menu_date, action, action_by, comments)
         VALUES (?, ?, 'approved', ?, ?)"
    );
    $stmt->execute([$menuId, $menuDate, current_user_id(), $comments]);

    // ── Thông báo bếp ────────────────────────────────────────────────
    $lunch   = $menu['lunch']  ?: '(không có)';
    $dinner  = $menu['dinner'] ?: '(không có)';
    $noteMsg = $comments ? "\n💬 Ghi chú admin: $comments" : '';

    pushMenuNotification(
        $conn,
        'kitchen_staff',
        $menu['submitted_by'] ?: null,   // gửi đúng người đã submit
        $menuId, $menuDate,
        'approved',
        "✅ Thực đơn ngày $menuDateFmt đã được duyệt",
        "Admin vừa duyệt thực đơn ngày $menuDateFmt.\n" .
        "🍱 Trưa: $lunch\n🌙 Tối: $dinner" . $noteMsg
    );

    $conn->commit();

    echo json_encode([
        "status"   => "success",
        "action"   => "approved",
        "message"  => "Đã duyệt thực đơn ngày $menuDateFmt.",
        "menu_id"  => $menuId,
        "menu_date"=> $menuDate,
    ]);

} catch (Exception $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
