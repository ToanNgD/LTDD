<?php
require_once 'config.php';
require_once 'auth.php';
start_session_if_needed();
require_role(['admin']);

try {
    // Ensure notices table has required columns (schema migration)
    $hasMsgCol     = table_column_exists($conn, 'notices', 'message');
    $hasTargetCol  = table_column_exists($conn, 'notices', 'target_role');
    $hasPostedBy   = table_column_exists($conn, 'notices', 'posted_by');
    $hasContentCol = table_column_exists($conn, 'notices', 'content');

    if (!$hasMsgCol) {
        $conn->exec("ALTER TABLE notices ADD COLUMN message TEXT NULL AFTER title");
        // Migrate existing data from content -> message
        if ($hasContentCol) {
            $conn->exec("UPDATE notices SET message = content WHERE message IS NULL OR message = ''");
        }
        $hasMsgCol = true;
    }
    if (!$hasTargetCol) {
        $conn->exec("ALTER TABLE notices ADD COLUMN target_role VARCHAR(30) NOT NULL DEFAULT 'all'");
    }
    if (!$hasPostedBy) {
        $conn->exec("ALTER TABLE notices ADD COLUMN posted_by INT NULL");
    }

    $stmt = $conn->query(
        "SELECT id, title, message, target_role, created_at FROM notices ORDER BY created_at DESC LIMIT 50"
    );
    $notices = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(["status" => "success", "data" => $notices]);
} catch (PDOException $e) {
    echo json_encode(["status" => "error", "data" => [], "message" => $e->getMessage()]);
}
?>
