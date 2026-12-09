<?php
/**
 * Admin-only data import — receives SQL dump and executes INSERT statements.
 * POST body: { "sql": "<sql content>" }
 * Only INSERT and TRUNCATE statements are allowed (no DROP/CREATE/ALTER).
 */
require_once 'config.php';
require_once 'auth.php';
start_session_if_needed();

if (current_role() !== 'admin') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Chỉ admin mới được import data.']);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
$sql_content = trim($input['sql'] ?? '');

if ($sql_content === '') {
    echo json_encode(['status' => 'error', 'message' => 'Không có nội dung SQL.']);
    exit;
}

// Safety: only allow INSERT, TRUNCATE, SET NAMES/FOREIGN_KEY
$statements = split_sql_statements($sql_content);
$allowed_prefixes = ['INSERT', 'TRUNCATE', 'SET NAMES', 'SET FOREIGN_KEY_CHECKS', 'SET @@'];

$executed = 0;
$skipped  = 0;
$errors   = [];

$conn->exec("SET FOREIGN_KEY_CHECKS=0");
foreach ($statements as $stmt) {
    $upper = strtoupper(ltrim($stmt));
    $allowed = false;
    foreach ($allowed_prefixes as $prefix) {
        if (strpos($upper, $prefix) === 0) { $allowed = true; break; }
    }
    if (!$allowed) { $skipped++; continue; }

    try {
        $conn->exec($stmt);
        $executed++;
    } catch (PDOException $e) {
        $errors[] = substr($stmt, 0, 80) . '... → ' . $e->getMessage();
    }
}
$conn->exec("SET FOREIGN_KEY_CHECKS=1");

echo json_encode([
    'status'   => empty($errors) ? 'success' : 'partial',
    'executed' => $executed,
    'skipped'  => $skipped,
    'errors'   => array_slice($errors, 0, 20),
    'message'  => "Đã thực thi $executed câu lệnh, bỏ qua $skipped, lỗi " . count($errors) . ".",
]);
