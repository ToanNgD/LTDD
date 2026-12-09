<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['employee', 'admin']);

$user_id = current_user_id();

function ensureComplaintSchema(PDO $conn): void {
    $conn->exec("CREATE TABLE IF NOT EXISTS meal_complaints (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NOT NULL,
        meal_date DATE NOT NULL,
        complaint_type VARCHAR(100) NOT NULL,
        content TEXT NOT NULL,
        evidence_images TEXT NULL,
        status ENUM('new','in_progress','resolved','rejected') DEFAULT 'new',
        admin_note TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_user_created (user_id, created_at),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $check = $conn->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'meal_complaints' AND COLUMN_NAME = 'evidence_images'");
    $check->execute();
    if ((int)$check->fetchColumn() === 0) {
        $conn->exec("ALTER TABLE meal_complaints ADD COLUMN evidence_images TEXT NULL AFTER content");
    }
}

try {
    ensureComplaintSchema($conn);

    $date   = isset($_GET['date'])   ? trim($_GET['date'])   : '';
    $type   = isset($_GET['type'])   ? trim($_GET['type'])   : '';
    $status = isset($_GET['status']) ? trim($_GET['status']) : '';
    $page   = max(1, intval($_GET['page']  ?? 1));
    $limit  = max(1, min(50, intval($_GET['limit'] ?? 5)));
    $offset = ($page - 1) * $limit;

    $where  = ['user_id = ?'];
    $params = [$user_id];

    if ($date !== '') {
        $where[]  = 'meal_date = ?';
        $params[] = $date;
    }
    if ($type !== '') {
        $where[]  = 'complaint_type = ?';
        $params[] = $type;
    }
    $allowed_statuses = ['new', 'in_progress', 'resolved', 'rejected'];
    if ($status !== '' && in_array($status, $allowed_statuses)) {
        $where[]  = 'status = ?';
        $params[] = $status;
    }

    $whereSql = 'WHERE ' . implode(' AND ', $where);

    $countStmt = $conn->prepare("SELECT COUNT(*) FROM meal_complaints $whereSql");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    $total_pages = max(1, (int)ceil($total / $limit));

    $stmt = $conn->prepare("SELECT id, meal_date, complaint_type, content, evidence_images, status, admin_note, created_at, updated_at
                            FROM meal_complaints
                            $whereSql
                            ORDER BY created_at DESC
                            LIMIT ? OFFSET ?");
    foreach ($params as $i => $v) {
        $stmt->bindValue($i + 1, $v);
    }
    $stmt->bindValue(count($params) + 1, $limit,  PDO::PARAM_INT);
    $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$row) {
        $images = [];
        if (!empty($row['evidence_images'])) {
            $decoded = json_decode($row['evidence_images'], true);
            if (is_array($decoded)) {
                $images = array_values(array_filter($decoded, function ($v) {
                    return is_string($v) && trim($v) !== '';
                }));
            }
        }
        $row['evidence_images'] = $images;
    }
    unset($row);

    echo json_encode([
        "status"      => "success",
        "data"        => $rows,
        "total"       => $total,
        "page"        => $page,
        "total_pages" => $total_pages
    ]);
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>