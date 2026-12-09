<?php
/**
 * mark_menu_expired.php
 * Chạy bằng cron job mỗi 15 phút:
 *
 *   * / 15 * * * * php /path/to/QLBA/api/mark_menu_expired.php >> /var/log/qlba_menu.log 2>&1
 *
 * Việc thực hiện:
 *  1. Gửi cảnh báo cho bếp & admin khi còn <= APPROVAL_WARN_HOURS giờ đến deadline
 *  2. Đánh dấu is_expired = 1 cho thực đơn pending quá deadline
 *  3. Gửi thông báo hết hạn cho bếp
 *
 * Có thể gọi qua HTTP (dùng nội bộ, không cần auth) hoặc CLI.
 */

// Cho phép chạy từ CLI hoặc HTTP nội bộ
if (PHP_SAPI !== 'cli') {
    // Nếu gọi qua HTTP, chỉ cho phép từ localhost
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
        http_response_code(403);
        echo json_encode(["status" => "error", "message" => "Forbidden"]);
        exit();
    }
    header('Content-Type: application/json; charset=utf-8');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/menu_approval_helpers.php';

$now         = new DateTime();
$warnCutoff  = (clone $now)->modify('+' . APPROVAL_WARN_HOURS . ' hours');
$log         = [];

try {
    ensureMenuApprovalColumns($conn);

    // ─── 0. Nhắc admin sau 15 giờ chưa duyệt ────────────────────────────
    $followUpHours = 15;
    $stmt = $conn->prepare(
        "SELECT dm.id, dm.menu_date, dm.approval_deadline, dm.submitted_at,
                dm.lunch, dm.dinner, dm.submitted_by,
                COALESCE(s.full_name, u.name) AS submitter_name
         FROM daily_menu dm
         LEFT JOIN users u ON u.id = dm.submitted_by
         LEFT JOIN students s ON s.user_id = dm.submitted_by
         WHERE dm.approval_status = 'pending_approval'
           AND dm.is_expired = 0
           AND dm.submitted_at IS NOT NULL
           AND dm.submitted_at <= DATE_SUB(NOW(), INTERVAL ? HOUR)
           AND dm.id NOT IN (
               SELECT DISTINCT menu_id FROM menu_notifications
               WHERE notif_type = 'followup_reminder'
                 AND created_at > DATE_SUB(NOW(), INTERVAL 12 HOUR)
           )"
    );
    $stmt->execute([$followUpHours]);
    $followUpMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($followUpMenus as $m) {
        $menuDateFmt = date('d/m/Y', strtotime($m['menu_date']));
        $deadlineFmt = $m['approval_deadline']
            ? date('H:i d/m/Y', strtotime($m['approval_deadline']))
            : '(không rõ)';
        $submitter   = $m['submitter_name'] ?: 'Nhân viên bếp';
        $lunch       = $m['lunch']  ?: '(chưa có)';
        $dinner      = $m['dinner'] ?: '(chưa có)';

        pushMenuNotification(
            $conn, 'admin', null,
            (int)$m['id'], $m['menu_date'],
            'followup_reminder',
            "🔔 Nhắc duyệt — Thực đơn {$menuDateFmt} chờ {$followUpHours}h",
            "$submitter gửi thực đơn ngày {$menuDateFmt} đã hơn {$followUpHours} giờ chưa được duyệt.\n" .
            "🍱 Trưa: {$lunch}\n🌙 Tối: {$dinner}\n" .
            "⏰ Hạn duyệt: {$deadlineFmt}. Vui lòng xem xét sớm."
        );

        $log[] = "FOLLOWUP: menu_id={$m['id']} date={$m['menu_date']} submitted_at={$m['submitted_at']}";
    }

    // ─── 1. Cảnh báo sắp hết hạn ────────────────────────────────────────
    // Tìm những thực đơn pending mà deadline nằm trong (now, now + WARN_HOURS]
    $stmt = $conn->prepare(
        "SELECT dm.id, dm.menu_date, dm.approval_deadline, dm.lunch, dm.dinner,
                dm.submitted_by,
                COALESCE(s.full_name, u.name) AS submitter_name
         FROM daily_menu dm
         LEFT JOIN users u ON u.id = dm.submitted_by
         LEFT JOIN students s ON s.user_id = dm.submitted_by
         WHERE dm.approval_status = 'pending_approval'
           AND dm.is_expired = 0
           AND dm.approval_deadline IS NOT NULL
           AND dm.approval_deadline > ?
           AND dm.approval_deadline <= ?
           AND dm.id NOT IN (
               SELECT DISTINCT menu_id FROM menu_notifications
               WHERE notif_type = 'deadline_warning'
                 AND created_at > DATE_SUB(NOW(), INTERVAL 3 HOUR)
           )"
    );
    $stmt->execute([
        $now->format('Y-m-d H:i:s'),
        $warnCutoff->format('Y-m-d H:i:s'),
    ]);
    $warnMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($warnMenus as $m) {
        $menuDateFmt = date('d/m/Y', strtotime($m['menu_date']));
        $deadlineDT  = new DateTime($m['approval_deadline']);
        $deadlineFmt = $deadlineDT->format('H:i d/m/Y');
        $minsLeft    = (int)(($deadlineDT->getTimestamp() - $now->getTimestamp()) / 60);
        $lunch       = $m['lunch']  ?: '(chưa có)';
        $dinner      = $m['dinner'] ?: '(chưa có)';

        // Cảnh báo admin
        pushMenuNotification(
            $conn, 'admin', null,
            (int)$m['id'], $m['menu_date'],
            'deadline_warning',
            "⚠️ Sắp hết hạn duyệt — {$menuDateFmt}",
            "Thực đơn ngày {$menuDateFmt} chưa được duyệt!\n" .
            "🍱 Trưa: {$lunch}\n🌙 Tối: {$dinner}\n" .
            "⏰ Deadline: {$deadlineFmt} (còn {$minsLeft} phút)"
        );

        // Cảnh báo bếp (người submit)
        if ($m['submitted_by']) {
            pushMenuNotification(
                $conn, 'kitchen_staff', (int)$m['submitted_by'],
                (int)$m['id'], $m['menu_date'],
                'deadline_warning',
                "⚠️ Thực đơn {$menuDateFmt} sắp hết hạn duyệt",
                "Thực đơn ngày {$menuDateFmt} vẫn chưa được admin duyệt.\n" .
                "⏰ Hạn duyệt: {$deadlineFmt} (còn {$minsLeft} phút).\n" .
                "Liên hệ admin nếu cần."
            );
        }

        $log[] = "WARN: menu_id={$m['id']} date={$m['menu_date']} deadline={$deadlineFmt} ({$minsLeft}m left)";
    }

    // ─── 2. Đánh dấu hết hạn ─────────────────────────────────────────────
    $stmt = $conn->prepare(
        "SELECT dm.id, dm.menu_date, dm.approval_deadline, dm.submitted_by
         FROM daily_menu dm
         WHERE dm.approval_status = 'pending_approval'
           AND dm.is_expired = 0
           AND dm.approval_deadline IS NOT NULL
           AND dm.approval_deadline <= ?"
    );
    $stmt->execute([$now->format('Y-m-d H:i:s')]);
    $expiredMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($expiredMenus as $m) {
        $menuDateFmt = date('d/m/Y', strtotime($m['menu_date']));

        // Cập nhật is_expired
        $conn->prepare("UPDATE daily_menu SET is_expired = 1 WHERE id = ?")
             ->execute([$m['id']]);

        // Log
        $conn->prepare(
            "INSERT INTO menu_approval_logs (menu_id, menu_date, action, action_by, comments)
             VALUES (?, ?, 'expired', NULL, ?)"
        )->execute([
            $m['id'], $m['menu_date'],
            "Tự động hết hạn lúc " . $now->format('H:i d/m/Y')
        ]);

        // Thông báo admin
        pushMenuNotification(
            $conn, 'admin', null,
            (int)$m['id'], $m['menu_date'],
            'expired',
            "🔴 Thực đơn {$menuDateFmt} đã hết hạn duyệt",
            "Thực đơn ngày {$menuDateFmt} đã quá hạn mà chưa được duyệt.\n" .
            "Bạn có thể xem và thêm ghi chú nếu cần."
        );

        // Thông báo bếp
        if ($m['submitted_by']) {
            pushMenuNotification(
                $conn, 'kitchen_staff', (int)$m['submitted_by'],
                (int)$m['id'], $m['menu_date'],
                'expired',
                "🔴 Thực đơn {$menuDateFmt} đã hết hạn không được duyệt",
                "Thực đơn ngày {$menuDateFmt} đã quá deadline mà admin chưa duyệt.\n" .
                "Thực đơn này sẽ không được áp dụng. Liên hệ admin để biết thêm."
            );
        }

        $log[] = "EXPIRED: menu_id={$m['id']} date={$m['menu_date']}";
    }

    $result = [
        "status"       => "success",
        "run_at"       => $now->format('Y-m-d H:i:s'),
        "followed_up"  => count($followUpMenus),
        "warned"       => count($warnMenus),
        "expired"      => count($expiredMenus),
        "log"          => $log,
    ];

    if (PHP_SAPI === 'cli') {
        echo "[" . $now->format('Y-m-d H:i:s') . "] mark_menu_expired: "
            . count($warnMenus) . " warned, " . count($expiredMenus) . " expired\n";
        foreach ($log as $l) echo "  $l\n";
    } else {
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

} catch (Exception $e) {
    $msg = "ERROR: " . $e->getMessage();
    if (PHP_SAPI === 'cli') echo $msg . "\n";
    else echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
