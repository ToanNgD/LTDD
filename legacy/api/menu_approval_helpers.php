<?php
/**
 * menu_approval_helpers.php
 * Các hàm dùng chung cho flow duyệt thực đơn.
 *
 * DEADLINE LOGIC:
 *  - Thực đơn cho ngày N phải được duyệt trước 08:00 ngày N-1
 *    (tức là trước khi nhân viên bắt đầu đăng ký suất ăn ngày hôm đó)
 *  - Ví dụ: thực đơn thứ Ba (2025-06-10) → deadline = 2025-06-09 08:00:00
 *
 *  * Bạn có thể đổi APPROVAL_DEADLINE_HOUR nếu muốn thay đổi giờ.
 */

define('APPROVAL_DEADLINE_HOUR', 8);   // 08:00 sáng ngày trước
define('APPROVAL_WARN_HOURS',    2);   // cảnh báo khi còn <= 2 tiếng

/**
 * Tính approval_deadline cho một menu_date.
 * Trả về DateTime (timezone server).
 */
function calcApprovalDeadline(string $menuDate): DateTime
{
    $deadline = new DateTime($menuDate);
    $deadline->modify('-1 day');
    $deadline->setTime(APPROVAL_DEADLINE_HOUR, 0, 0);
    return $deadline;
}

/**
 * Kiểm tra deadline đã qua chưa.
 */
function isDeadlinePassed(string $menuDate): bool
{
    return calcApprovalDeadline($menuDate) < new DateTime();
}

/**
 * Số giây còn lại đến deadline (âm nếu đã qua).
 */
function secondsUntilDeadline(string $menuDate): int
{
    return calcApprovalDeadline($menuDate)->getTimestamp() - (new DateTime())->getTimestamp();
}

/**
 * Ghi một thông báo vào bảng menu_notifications.
 *
 * @param PDO    $conn
 * @param string $recipientRole  'kitchen_staff' | 'admin' | 'all'
 * @param int|null $recipientId  NULL = broadcast theo role
 * @param int|null $menuId
 * @param string|null $menuDate
 * @param string $notifType      submitted|approved|rejected|deadline_warning|expired
 * @param string $title
 * @param string $message
 */
function pushMenuNotification(
    PDO    $conn,
    string $recipientRole,
    ?int   $recipientId,
    ?int   $menuId,
    ?string $menuDate,
    string $notifType,
    string $title,
    string $message
): void {
    $stmt = $conn->prepare(
        "INSERT INTO menu_notifications
            (recipient_role, recipient_id, menu_id, menu_date, notif_type, title, message)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([
        $recipientRole,
        $recipientId,
        $menuId,
        $menuDate,
        $notifType,
        $title,
        $message,
    ]);
}

/**
 * Đảm bảo cột approval_deadline & admin_note & is_expired tồn tại.
 * Gọi một lần khi cần (ít tốn kém nếu đã có).
 */
function ensureMenuApprovalColumns(PDO $conn): void
{
    static $done = false;
    if ($done) return;

    $cols = [];
    $r = $conn->query("SHOW COLUMNS FROM daily_menu");
    foreach ($r->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $cols[] = $c['Field'];
    }

    if (!in_array('approval_deadline', $cols)) {
        $conn->exec("ALTER TABLE daily_menu
            ADD COLUMN approval_deadline DATETIME NULL");
    }
    if (!in_array('admin_note', $cols)) {
        $conn->exec("ALTER TABLE daily_menu
            ADD COLUMN admin_note TEXT NULL");
    }
    if (!in_array('is_expired', $cols)) {
        $conn->exec("ALTER TABLE daily_menu
            ADD COLUMN is_expired TINYINT(1) NOT NULL DEFAULT 0");
    }

    // Tạo bảng phụ trợ ở đây — DDL không được chạy bên trong transaction
    $conn->exec("CREATE TABLE IF NOT EXISTS menu_notifications (
        id              INT PRIMARY KEY AUTO_INCREMENT,
        recipient_role  ENUM('kitchen_staff','admin','all') NOT NULL,
        recipient_id    INT NULL,
        menu_id         INT NULL,
        menu_date       DATE NULL,
        notif_type      VARCHAR(60) NOT NULL,
        title           VARCHAR(200) NOT NULL,
        message         TEXT NOT NULL,
        is_read         TINYINT(1) NOT NULL DEFAULT 0,
        created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_recipient (recipient_role, recipient_id, is_read),
        INDEX idx_menu (menu_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->exec("CREATE TABLE IF NOT EXISTS menu_approval_logs (
        id         INT PRIMARY KEY AUTO_INCREMENT,
        menu_id    INT NULL,
        menu_date  DATE NULL,
        action     VARCHAR(60) NOT NULL,
        action_by  INT NULL,
        comments   TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_menu (menu_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $done = true;
}
?>
