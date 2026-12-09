<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);
require_permission($conn, 'menu', 'can_create');

$input = json_decode(file_get_contents('php://input'), true);
$menus = $input['menus'] ?? [];

if (empty($menus)) {
    echo json_encode(['status' => 'error', 'message' => 'Không có thực đơn nào để lưu.']);
    exit;
}

$saved_count = 0;
$skipped = [];
$user_id = current_user_id();

try {
    $conn->beginTransaction();

    $checkStmt = $conn->prepare("SELECT approval_status, is_expired FROM daily_menu WHERE menu_date = ? LIMIT 1");
    $insertStmt = $conn->prepare("
        INSERT INTO daily_menu (menu_date, lunch, dinner, created_by, approval_status)
        VALUES (:menu_date, :lunch, :dinner, :created_by, 'draft')
        ON DUPLICATE KEY UPDATE
            lunch = VALUES(lunch),
            dinner = VALUES(dinner),
            updated_at = NOW(),
            approval_status = 'draft',
            rejection_reason = NULL
    ");

    $today5   = new DateTime('today');
    $maxDate5 = (new DateTime('today'))->modify('+5 days');
    $isKitchen = current_role() === 'kitchen_staff';

    foreach ($menus as $menu) {
        $date  = $menu['date']   ?? '';
        $lunch = $menu['lunch']  ?? '';
        $dinner= $menu['dinner'] ?? '';
        if (empty($date) || (empty($lunch) && empty($dinner))) continue;

        // Limit kitchen_staff to 5-day window
        if ($isKitchen) {
            $menuDT = DateTime::createFromFormat('Y-m-d', $date);
            if (!$menuDT || $menuDT < $today5 || $menuDT > $maxDate5) {
                $skipped[] = "$date (ngoài phạm vi 5 ngày cho phép, tối đa đến " . $maxDate5->format('d/m/Y') . ")";
                continue;
            }
        }

        // Check current status — block overwrite of approved or non-expired pending
        $checkStmt->execute([$date]);
        $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            $st = $existing['approval_status'];
            $exp = intval($existing['is_expired']);
            if ($st === 'approved') {
                $skipped[] = "$date (đã được duyệt, không thể thay đổi)";
                continue;
            }
            if ($st === 'pending_approval' && $exp === 0) {
                // Allow re-draft if the approval deadline hasn't passed yet
                $menuDeadline = (new DateTime($date))->modify('-1 day')->setTime(8, 0, 0);
                if ($menuDeadline <= new DateTime()) {
                    $skipped[] = "$date (đang chờ admin duyệt, đã qua hạn chỉnh sửa lúc " . $menuDeadline->format('H:i d/m/Y') . ")";
                    continue;
                }
                // Deadline not yet passed — fall through; INSERT resets status to 'draft'
            }
        }

        $insertStmt->execute([
            ':menu_date'  => $date,
            ':lunch'      => $lunch,
            ':dinner'     => $dinner,
            ':created_by' => $user_id,
        ]);
        $saved_count++;
    }

    $conn->commit();

    $msg = "Đã lưu {$saved_count} thực đơn bản nháp.";
    if (!empty($skipped)) $msg .= ' Bỏ qua: ' . implode('; ', $skipped) . '.';

    echo json_encode([
        'status'      => 'success',
        'message'     => $msg,
        'saved_count' => $saved_count,
        'skipped'     => $skipped,
    ]);

} catch (PDOException $e) {
    $conn->rollBack();
    echo json_encode(['status' => 'error', 'message' => 'Lỗi cơ sở dữ liệu: ' . $e->getMessage()]);
}
