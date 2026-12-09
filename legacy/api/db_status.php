<?php
/**
 * db_status.php
 * Simple diagnostics for local debugging: checks DB connection, users table and columns.
 * Usage: open http://localhost/QLBA/api/db_status.php
 */
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$out = [
    'ok' => false,
    'message' => '',
    'details' => new stdClass(),
];

try {
    // test simple query
    $stmt = $conn->query("SELECT 1");
    $stmt->fetchColumn();

    // check users table
    $tstmt = $conn->prepare("SHOW TABLES LIKE 'users'");
    $tstmt->execute();
    $hasUsers = (bool)$tstmt->fetchColumn();

    $out['ok'] = true;
    $out['details']->has_users_table = $hasUsers;

    if ($hasUsers) {
        // check columns
        $cols = [];
        $cstmt = $conn->query("SHOW COLUMNS FROM users");
        foreach ($cstmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $cols[] = $c['Field'];
        }
        $out['details']->users_columns = $cols;

        // counts
        $countStmt = $conn->query("SELECT COUNT(*) AS cnt FROM users");
        $out['details']->users_count = (int)$countStmt->fetchColumn();

        // sample users (no password values)
        $sample = [];
        $sstmt = $conn->query("SELECT id, email, role, is_approved, is_blocked FROM users LIMIT 10");
        foreach ($sstmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $sample[] = $r;
        }
        $out['details']->sample_users = $sample;
    }

    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    $out['ok'] = false;
    $out['message'] = 'Exception: ' . $e->getMessage();
    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

?>
