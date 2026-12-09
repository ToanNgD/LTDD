<?php
require_once 'config.php';
require_once 'auth.php';
start_session_if_needed();
require_role(['kitchen_staff', 'admin']);
require_permission($conn, 'menu', 'can_create');

$input         = json_decode(file_get_contents('php://input'), true);
$date          = trim($input['date']          ?? '');
$breakfast     = trim($input['breakfast']     ?? '');
$lunch         = trim($input['lunch']         ?? '');
$dinner        = trim($input['dinner']        ?? '');
$kitchen_notes = trim($input['kitchen_notes'] ?? '');

if (!$date) {
    echo json_encode(["status" => "error", "message" => "Ngày không được để trống."]);
    exit();
}

// Limit kitchen_staff: only save within 5 days from today
if (current_role() === 'kitchen_staff') {
    $today   = new DateTime('today');
    $maxDate = (new DateTime('today'))->modify('+5 days');
    $menuDT  = DateTime::createFromFormat('Y-m-d', $date);
    if (!$menuDT || $menuDT < $today || $menuDT > $maxDate) {
        echo json_encode(["status" => "error", "message" => "Chỉ được tạo thực đơn trong vòng 5 ngày tới (từ hôm nay đến " . $maxDate->format('d/m/Y') . ")."]);
        exit();
    }
}

try {
    // Ensure extra columns exist (schema migration, runs once)
    foreach ([
        ['breakfast',      "ALTER TABLE daily_menu ADD COLUMN breakfast TEXT NULL AFTER menu_date"],
        ['kitchen_notes',  "ALTER TABLE daily_menu ADD COLUMN kitchen_notes TEXT NULL"],
        ['submitted_by',   "ALTER TABLE daily_menu ADD COLUMN submitted_by INT NULL"],
        ['submitted_at',   "ALTER TABLE daily_menu ADD COLUMN submitted_at DATETIME NULL"],
        ['approved_by',    "ALTER TABLE daily_menu ADD COLUMN approved_by INT NULL"],
        ['approved_at',    "ALTER TABLE daily_menu ADD COLUMN approved_at DATETIME NULL"],
        ['rejection_reason',"ALTER TABLE daily_menu ADD COLUMN rejection_reason TEXT NULL"],
        ['updated_at',     "ALTER TABLE daily_menu ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"],
    ] as [$col, $ddl]) {
        if (!table_column_exists($conn, 'daily_menu', $col)) {
            try { $conn->exec($ddl); } catch (PDOException $e) {}
        }
    }

    $sql = "INSERT INTO daily_menu (menu_date, breakfast, lunch, dinner, kitchen_notes, approval_status, created_by, updated_at)
            VALUES (?, ?, ?, ?, ?, 'draft', ?, NOW())
            ON DUPLICATE KEY UPDATE
                breakfast       = VALUES(breakfast),
                lunch           = VALUES(lunch),
                dinner          = VALUES(dinner),
                kitchen_notes   = VALUES(kitchen_notes),
                approval_status = IF(approval_status = 'approved', approval_status, 'draft'),
                created_by      = VALUES(created_by),
                updated_at      = NOW()";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$date, $breakfast, $lunch, $dinner, $kitchen_notes, current_user_id()]);

    $menuId = 0;
    $updated_at = date('Y-m-d H:i:s');
    try {
        $idStmt = $conn->prepare("SELECT id, updated_at FROM daily_menu WHERE menu_date = ? LIMIT 1");
        $idStmt->execute([$date]);
        $row = $idStmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $menuId = intval($row['id']);
            $updated_at = $row['updated_at'] ?? date('Y-m-d H:i:s');
        }
    } catch (PDOException $e) {}

    echo json_encode([
        "status"    => "success",
        "message"   => "Đã lưu bản nháp thực đơn.",
        "menu_id"   => $menuId,
        "menu_date" => $date,
        "version"   => strtotime($updated_at)
    ]);
} catch (PDOException $e) {
    echo json_encode(["status" => "error", "message" => "Lỗi CSDL: " . $e->getMessage()]);
}
?>
