<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'menu_approval_helpers.php';

require_role(['kitchen_staff', 'admin']);
require_permission($conn, 'menu', 'can_create');

$input = json_decode(file_get_contents('php://input'), true);
$dates = $input['dates'] ?? [];

if (empty($dates)) {
    echo json_encode(['status' => 'error', 'message' => 'Không có ngày nào được chọn.']);
    exit;
}

$submitted_count = 0;
$skipped = [];
$user_id = current_user_id();

try {
    ensureMenuApprovalColumns($conn);

    // Get submitter name (try students first, fall back to users.name)
    $userStmt = $conn->prepare("SELECT COALESCE(s.full_name, u.name) AS display_name FROM users u LEFT JOIN students s ON s.user_id = u.id WHERE u.id = ? LIMIT 1");
    $userStmt->execute([$user_id]);
    $submitter = ($userStmt->fetchColumn() ?: 'Nhân viên bếp');

    $isKitchen5 = current_role() === 'kitchen_staff';
    $maxDate5   = (new DateTime('today'))->modify('+5 days');

    foreach ($dates as $date) {
        // Limit kitchen_staff to 5-day window
        if ($isKitchen5) {
            $menuDT = new DateTime($date);
            if ($menuDT > $maxDate5) {
                $skipped[] = "$date (ngoài phạm vi 5 ngày, tối đa " . $maxDate5->format('d/m/Y') . ")";
                continue;
            }
        }

        // Lookup menu for this date
        $menuStmt = $conn->prepare(
            "SELECT id, menu_date, lunch, dinner, approval_status FROM daily_menu WHERE menu_date = ? LIMIT 1"
        );
        $menuStmt->execute([$date]);
        $menu = $menuStmt->fetch(PDO::FETCH_ASSOC);

        if (!$menu) {
            $skipped[] = "$date (chưa có thực đơn)";
            continue;
        }
        if (!in_array($menu['approval_status'], ['draft', 'rejected'])) {
            $skipped[] = "$date (trạng thái: {$menu['approval_status']})";
            continue;
        }

        $deadline = calcApprovalDeadline($date);
        $now = new DateTime();

        if ($deadline <= $now) {
            $skipped[] = "$date (đã qua hạn duyệt " . $deadline->format('H:i d/m/Y') . ")";
            continue;
        }

        $deadlineStr = $deadline->format('Y-m-d H:i:s');
        $hoursLeft   = round(($deadline->getTimestamp() - $now->getTimestamp()) / 3600, 1);

        $conn->beginTransaction();

        $conn->prepare(
            "UPDATE daily_menu
             SET approval_status  = 'pending_approval',
                 submitted_by     = ?,
                 submitted_at     = NOW(),
                 approval_deadline= ?,
                 is_expired       = 0,
                 admin_note       = NULL,
                 rejection_reason = NULL
             WHERE id = ?"
        )->execute([$user_id, $deadlineStr, $menu['id']]);

        $conn->prepare(
            "INSERT INTO menu_approval_logs (menu_id, menu_date, action, action_by, comments)
             VALUES (?, ?, 'submitted', ?, ?)"
        )->execute([
            $menu['id'], $date, $user_id,
            "Gửi duyệt (batch) lúc " . $now->format('H:i d/m/Y') . " — hạn: " . $deadline->format('H:i d/m/Y')
        ]);

        $menuDateFmt = date('d/m/Y', strtotime($date));
        $deadlineFmt = $deadline->format('H:i d/m/Y');
        $lunch  = $menu['lunch']  ?: '(chưa có)';
        $dinner = $menu['dinner'] ?: '(chưa có)';

        pushMenuNotification(
            $conn, 'admin', null,
            (int)$menu['id'], $date,
            'submitted',
            "📋 Thực đơn mới chờ duyệt — $menuDateFmt",
            "$submitter vừa gửi thực đơn ngày $menuDateFmt.\n" .
            "🍱 Trưa: $lunch\n🌙 Tối: $dinner\n" .
            "⏰ Hạn duyệt: $deadlineFmt (còn {$hoursLeft}h)"
        );

        pushMenuNotification(
            $conn, 'kitchen_staff', $user_id,
            (int)$menu['id'], $date,
            'submitted',
            "✅ Đã gửi thực đơn ngày $menuDateFmt",
            "Thực đơn ngày $menuDateFmt đã được gửi đến admin.\n⏰ Hạn duyệt: $deadlineFmt."
        );

        $conn->commit();
        $submitted_count++;
    }

    $msg = "Đã gửi duyệt {$submitted_count} thực đơn.";
    if (!empty($skipped)) {
        $msg .= ' Bỏ qua: ' . implode('; ', $skipped) . '.';
    }

    echo json_encode([
        'status'          => 'success',
        'message'         => $msg,
        'submitted_count' => $submitted_count,
        'skipped'         => $skipped,
    ]);

} catch (Exception $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    echo json_encode(['status' => 'error', 'message' => 'Lỗi: ' . $e->getMessage()]);
}
