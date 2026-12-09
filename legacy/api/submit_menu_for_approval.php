<?php
/**
 * API: Submit Menu for Approval
 * - Đổi trạng thái draft/rejected → pending_approval
 * - Tính approval_deadline = 08:00 ngày trước ngày ăn
 * - Gửi thông báo cho admin ngay lập tức
 * - Gửi xác nhận lại cho bếp (đã gửi thành công)
 */

require_once 'config.php';
require_once 'auth.php';
require_once 'menu_approval_helpers.php';

require_role(['kitchen_staff', 'admin']);
require_permission($conn, 'menu', 'can_create');

$input         = json_decode(file_get_contents('php://input'), true);
$menuId        = isset($input['menu_id'])   ? intval($input['menu_id'])   : 0;
$menuDateInput = isset($input['menu_date']) ? trim($input['menu_date'])   : '';

try {
    ensureMenuApprovalColumns($conn);

    // Fallback: resolve menu_id from menu_date when id is missing/zero
    if ($menuId <= 0) {
        if (empty($menuDateInput)) {
            echo json_encode(["status" => "error", "message" => "Cần menu_id hoặc menu_date."]);
            exit();
        }
        $lookupStmt = $conn->prepare("SELECT id FROM daily_menu WHERE menu_date = ? LIMIT 1");
        $lookupStmt->execute([$menuDateInput]);
        $row = $lookupStmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            echo json_encode(["status" => "error", "message" => "Không tìm thấy thực đơn ngày $menuDateInput. Vui lòng lưu bản nháp trước."]);
            exit();
        }
        $menuId = intval($row['id']);
    }

    $conn->beginTransaction();

    // Lấy thông tin menu
    $stmt = $conn->prepare(
        "SELECT dm.id, dm.menu_date, dm.lunch, dm.dinner, dm.approval_status,
                COALESCE(s.full_name, u.name) AS submitter_name
         FROM daily_menu dm
         LEFT JOIN users u ON u.id = ?
         LEFT JOIN students s ON s.user_id = ?
         WHERE dm.id = ?"
    );
    $stmt->execute([current_user_id(), current_user_id(), $menuId]);
    $menu = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$menu) {
        throw new Exception("Không tìm thấy thực đơn.");
    }
    if (!in_array($menu['approval_status'], ['draft', 'rejected'])) {
        throw new Exception("Chỉ có thể gửi duyệt thực đơn đang ở trạng thái nháp hoặc bị từ chối.");
    }

    $menuDate  = $menu['menu_date'];

    // Limit kitchen_staff: cannot submit menus more than 5 days ahead
    if (current_role() === 'kitchen_staff') {
        $maxDate = (new DateTime('today'))->modify('+5 days');
        $menuDT  = new DateTime($menuDate);
        if ($menuDT > $maxDate) {
            throw new Exception("Chỉ được gửi duyệt thực đơn trong vòng 5 ngày tới (tối đa đến " . $maxDate->format('d/m/Y') . ").");
        }
    }

    // Kiểm tra deadline chưa qua
    $deadline  = calcApprovalDeadline($menuDate);
    $now       = new DateTime();

    if ($deadline <= $now) {
        throw new Exception(
            "Đã qua hạn gửi duyệt cho thực đơn ngày $menuDate. " .
            "Deadline là " . $deadline->format('H:i d/m/Y') . "."
        );
    }

    $deadlineStr = $deadline->format('Y-m-d H:i:s');
    $secsLeft    = $deadline->getTimestamp() - $now->getTimestamp();
    $hoursLeft   = round($secsLeft / 3600, 1);

    // Cập nhật trạng thái + deadline
    $stmt = $conn->prepare(
        "UPDATE daily_menu
         SET approval_status  = 'pending_approval',
             submitted_by     = ?,
             submitted_at     = NOW(),
             approval_deadline= ?,
             is_expired       = 0,
             admin_note       = NULL,
             rejection_reason = NULL
         WHERE id = ?"
    );
    $stmt->execute([current_user_id(), $deadlineStr, $menuId]);

    // Log
    $stmt = $conn->prepare(
        "INSERT INTO menu_approval_logs (menu_id, menu_date, action, action_by, comments)
         VALUES (?, ?, 'submitted', ?, ?)"
    );
    $stmt->execute([
        $menuId,
        $menuDate,
        current_user_id(),
        "Gửi duyệt lúc " . $now->format('H:i d/m/Y') . " — hạn duyệt: " . $deadline->format('H:i d/m/Y')
    ]);

    $submitter   = $menu['submitter_name'] ?: 'Nhân viên bếp';
    $menuDateFmt = date('d/m/Y', strtotime($menuDate));
    $deadlineFmt = $deadline->format('H:i d/m/Y');
    $lunch       = $menu['lunch']  ?: '(chưa có)';
    $dinner      = $menu['dinner'] ?: '(chưa có)';

    // Thông báo → admin
    pushMenuNotification(
        $conn,
        'admin', null,
        $menuId, $menuDate,
        'submitted',
        "📋 Thực đơn mới chờ duyệt — $menuDateFmt",
        "$submitter vừa gửi thực đơn ngày $menuDateFmt.\n" .
        "🍱 Trưa: $lunch\n🌙 Tối: $dinner\n" .
        "⏰ Hạn duyệt: $deadlineFmt (còn {$hoursLeft}h)"
    );

    // Thông báo xác nhận → bếp (người gửi)
    pushMenuNotification(
        $conn,
        'kitchen_staff', current_user_id(),
        $menuId, $menuDate,
        'submitted',
        "✅ Đã gửi thực đơn ngày $menuDateFmt",
        "Thực đơn ngày $menuDateFmt đã được gửi đến admin.\n" .
        "⏰ Admin cần duyệt trước $deadlineFmt."
    );

    $conn->commit();

    echo json_encode([
        "status"            => "success",
        "message"           => "Đã gửi thực đơn ngày $menuDateFmt đến admin.",
        "menu_id"           => $menuId,
        "menu_date"         => $menuDate,
        "approval_deadline" => $deadlineStr,
        "deadline_display"  => $deadlineFmt,
        "hours_remaining"   => $hoursLeft,
    ]);

} catch (Exception $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
