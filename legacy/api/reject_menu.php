<?php
/**
 * API: Reject Menu
 * - Admin từ chối thực đơn với lý do cụ thể
 * - Gửi thông báo ngay đến bếp kèm lý do
 */

require_once 'config.php';
require_once 'auth.php';
require_once 'menu_approval_helpers.php';

require_role(['admin']);

$input  = json_decode(file_get_contents('php://input'), true);
$menuId = isset($input['menu_id']) ? intval($input['menu_id']) : 0;
$reason = isset($input['reason'])  ? trim($input['reason'])   : '';

if ($menuId <= 0) {
    echo json_encode(["status" => "error", "message" => "Menu ID là bắt buộc."]);
    exit();
}
if (empty($reason)) {
    echo json_encode(["status" => "error", "message" => "Vui lòng nhập lý do từ chối."]);
    exit();
}

try {
    ensureMenuApprovalColumns($conn);
    $conn->beginTransaction();

    $stmt = $conn->prepare(
        "SELECT dm.id, dm.menu_date, dm.approval_status, dm.submitted_by,
                dm.is_expired, dm.approval_deadline
         FROM daily_menu dm WHERE dm.id = ?"
    );
    $stmt->execute([$menuId]);
    $menu = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$menu) throw new Exception("Không tìm thấy thực đơn.");
    if ($menu['approval_status'] === 'approved') {
        throw new Exception("Không thể từ chối thực đơn đã được duyệt.");
    }

    $menuDate    = $menu['menu_date'];
    $menuDateFmt = date('d/m/Y', strtotime($menuDate));

    $stmt = $conn->prepare(
        "UPDATE daily_menu
         SET approval_status  = 'rejected',
             rejection_reason = ?
         WHERE id = ?"
    );
    $stmt->execute([$reason, $menuId]);

    $stmt = $conn->prepare(
        "INSERT INTO menu_approval_logs (menu_id, menu_date, action, action_by, comments)
         VALUES (?, ?, 'rejected', ?, ?)"
    );
    $stmt->execute([$menuId, $menuDate, current_user_id(), $reason]);

    // Thông báo bếp
    pushMenuNotification(
        $conn,
        'kitchen_staff',
        $menu['submitted_by'] ?: null,
        $menuId, $menuDate,
        'rejected',
        "❌ Thực đơn ngày $menuDateFmt bị từ chối",
        "Admin đã từ chối thực đơn ngày $menuDateFmt.\n" .
        "📝 Lý do: $reason\n" .
        "➡️ Vui lòng chỉnh sửa và gửi lại."
    );

    $conn->commit();

    echo json_encode([
        "status"           => "success",
        "message"          => "Đã từ chối thực đơn ngày $menuDateFmt.",
        "menu_id"          => $menuId,
        "menu_date"        => $menuDate,
        "rejection_reason" => $reason,
    ]);

} catch (Exception $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
