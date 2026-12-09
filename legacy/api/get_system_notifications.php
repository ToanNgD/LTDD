<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'menu_approval_helpers.php';

require_role(['employee', 'kitchen_staff', 'admin']);

$userId = current_user_id();
$role = current_role();

try {
    $items = [];

    $now = new DateTime();
    $cutoff = new DateTime('tomorrow');
    $cutoff->setTime(8, 0, 0);
    $remain = max(0, $cutoff->getTimestamp() - $now->getTimestamp());
    $hh = str_pad((string) floor($remain / 3600), 2, '0', STR_PAD_LEFT);
    $mm = str_pad((string) floor(($remain % 3600) / 60), 2, '0', STR_PAD_LEFT);

    $items[] = [
        'type' => 'registration_deadline',
        'priority' => 'warning',
        'title' => 'Hạn đăng ký suất ăn',
        'message' => 'Con ' . $hh . ':' . $mm . ' đến hạn chốt 08:00 sáng ngày mai cho suất ăn ngày mai.'
    ];

    if ($role === 'employee') {
        $stmtNoShow = $conn->prepare("SELECT meal_date FROM meal_attendance WHERE user_id = ? AND status = 'no_show' ORDER BY meal_date DESC LIMIT 1");
        $stmtNoShow->execute([$userId]);
        $ns = $stmtNoShow->fetch(PDO::FETCH_ASSOC);
        if ($ns) {
            $items[] = [
                'type' => 'no_show',
                'priority' => 'danger',
                'title' => 'Cảnh báo no-show',
                'message' => 'Bạn có suất ăn no-show vào ngày ' . $ns['meal_date'] . '.'
            ];
        }

        // Khiếu nại vừa được xử lý (trong 3 ngày gần nhất)
        try {
            $stmtResolved = $conn->prepare(
                "SELECT id, meal_date, status, admin_note, updated_at
                 FROM meal_complaints
                 WHERE user_id = ?
                   AND status IN ('resolved','rejected')
                   AND updated_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)
                 ORDER BY updated_at DESC LIMIT 5"
            );
            $stmtResolved->execute([$userId]);
            $resolvedComplaints = $stmtResolved->fetchAll(PDO::FETCH_ASSOC);
            foreach ($resolvedComplaints as $rc) {
                $statusLabel = $rc['status'] === 'resolved' ? 'đã được giải quyết' : 'bị từ chối';
                $noteText = $rc['admin_note'] ? (' — ' . mb_substr($rc['admin_note'], 0, 60)) : '';
                $items[] = [
                    'type'     => 'complaint_resolved',
                    'priority' => $rc['status'] === 'resolved' ? 'success' : 'warning',
                    'title'    => 'Khiếu nại ngày ' . $rc['meal_date'] . ' ' . $statusLabel,
                    'message'  => 'Khiếu nại suất ăn ngày ' . $rc['meal_date'] . ' của bạn ' . $statusLabel . $noteText . '.',
                ];
            }
        } catch (Exception $e) { /* table may not exist yet */ }

        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $stmtMenu = $conn->prepare("SELECT approval_status FROM daily_menu WHERE menu_date = ? LIMIT 1");
        $stmtMenu->execute([$tomorrow]);
        $menu = $stmtMenu->fetch(PDO::FETCH_ASSOC);
        if ($menu && $menu['approval_status'] === 'approved') {
            $items[] = [
                'type' => 'menu_approved',
                'priority' => 'success',
                'title' => 'Thực đơn đã được duyệt',
                'message' => 'Thực đơn ngày mai đã được duyệt và công bố cho nhân viên.'
            ];
        }
    }

    if (in_array($role, ['kitchen_staff', 'admin'])) {
        // Thực đơn chờ duyệt
        $stmtPending = $conn->query("SELECT COUNT(*) FROM daily_menu WHERE approval_status = 'pending_approval' AND is_expired = 0");
        $pending = intval($stmtPending->fetchColumn());
        if ($pending > 0) {
            $items[] = [
                'type'     => 'pending_menu_approval',
                'priority' => 'info',
                'title'    => 'Thực đơn chờ duyệt',
                'message'  => 'Có ' . $pending . ' thực đơn đang chờ admin duyệt.'
            ];
        }

        // Cảnh báo sắp hết deadline
        $warnLimit = (new DateTime())->modify('+' . APPROVAL_WARN_HOURS . ' hours')->format('Y-m-d H:i:s');
        $nowStr    = (new DateTime())->format('Y-m-d H:i:s');
        $stmtWarn  = $conn->prepare(
            "SELECT id, menu_date, approval_deadline FROM daily_menu
             WHERE approval_status = 'pending_approval'
               AND is_expired = 0
               AND approval_deadline IS NOT NULL
               AND approval_deadline > ?
               AND approval_deadline <= ?"
        );
        $stmtWarn->execute([$nowStr, $warnLimit]);
        $warnMenus = $stmtWarn->fetchAll(PDO::FETCH_ASSOC);
        foreach ($warnMenus as $wm) {
            $dl = new DateTime($wm['approval_deadline']);
            $minsLeft = max(0, (int)(($dl->getTimestamp() - time()) / 60));
            $items[] = [
                'type'     => 'deadline_warning',
                'priority' => 'warning',
                'title'    => '⚠️ Sắp hết hạn duyệt — ' . date('d/m/Y', strtotime($wm['menu_date'])),
                'message'  => 'Thực đơn ngày ' . date('d/m/Y', strtotime($wm['menu_date']))
                            . ' chưa được duyệt. Còn ' . $minsLeft . ' phút!'
            ];
        }

        // Thực đơn đã hết hạn — chỉ admin cần xử lý
        if ($role === 'admin') {
            $stmtExp = $conn->query("SELECT COUNT(*) FROM daily_menu WHERE is_expired = 1 AND menu_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
            $expCount = intval($stmtExp->fetchColumn());
            if ($expCount > 0) {
                $items[] = [
                    'type'     => 'expired_menu',
                    'priority' => 'danger',
                    'title'    => '🔴 Thực đơn hết hạn duyệt',
                    'message'  => 'Có ' . $expCount . ' thực đơn đã quá hạn duyệt mà chưa được xử lý (7 ngày gần nhất).',
                ];
            }
        }

        // Thông báo menu chưa đọc
        $stmtNotif = $conn->prepare(
            "SELECT COUNT(*) FROM menu_notifications
             WHERE is_read = 0
               AND (recipient_id = ? OR (recipient_id IS NULL AND recipient_role IN (?, 'all')))"
        );
        $stmtNotif->execute([$userId, $role]);
        $unreadNotifs = intval($stmtNotif->fetchColumn());
        if ($unreadNotifs > 0) {
            $items[] = [
                'type'         => 'menu_notification',
                'priority'     => 'info',
                'title'        => 'Thông báo thực đơn',
                'message'      => 'Bạn có ' . $unreadNotifs . ' thông báo thực đơn chưa đọc.',
                'unread_count' => $unreadNotifs,
            ];
        }

        $conn->exec("CREATE TABLE IF NOT EXISTS ingredients (
            id INT PRIMARY KEY AUTO_INCREMENT,
            name VARCHAR(120) NOT NULL,
            unit VARCHAR(20) NOT NULL DEFAULT 'kg',
            stock_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            per_meal_norm DECIMAL(10,4) NOT NULL DEFAULT 0,
            low_stock_threshold DECIMAL(12,2) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $stmtLow = $conn->query("SELECT COUNT(*) FROM ingredients WHERE is_active = 1 AND stock_qty <= low_stock_threshold");
        $lowCount = intval($stmtLow->fetchColumn());
        if ($lowCount > 0) {
            $items[] = [
                'type' => 'low_stock',
                'priority' => 'danger',
                'title' => 'Cảnh báo thiếu hàng',
                'message' => 'Có ' . $lowCount . ' nguyên liệu đang dưới ngưỡng tồn kho.'
            ];
        }
    }

    echo json_encode(["status" => "success", "data" => $items]);
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>