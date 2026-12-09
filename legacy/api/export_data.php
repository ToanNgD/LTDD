<?php
/**
 * Admin-only data export — generates SQL INSERT dump for all data tables.
 * Usage: GET api/export_data.php  (must be logged in as admin)
 */
require_once 'config.php';
require_once 'auth.php';
start_session_if_needed();

if (current_role() !== 'admin') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Chỉ admin mới được export data.']);
    exit;
}

// Tables to export, in dependency order (parent before child)
$tables = [
    'users',
    'students',
    'suppliers',
    'ingredients',
    'daily_menu',
    'ingredient_recipes',
    'inventory_transactions',
    'purchase_orders',
    'meal_attendance',
    'meal_registration_history',
    'meal_complaints',
    'notices',
    'role_permissions',
    'user_face_data',
];

function quote_val($v): string {
    if ($v === null) return 'NULL';
    $v = str_replace(['\\', "'", "\0", "\n", "\r"], ['\\\\', "\\'", '\\0', '\\n', '\\r'], $v);
    return "'" . $v . "'";
}

// Build SQL string in memory (no nested ob_start)
$lines = [];
$lines[] = '-- QLBA Data Export';
$lines[] = '-- Generated: ' . date('Y-m-d H:i:s');
$lines[] = '-- Import on production via Admin → Báo cáo → Import Data';
$lines[] = '';
$lines[] = 'SET FOREIGN_KEY_CHECKS=0;';
$lines[] = 'SET NAMES utf8mb4;';
$lines[] = '';

foreach ($tables as $table) {
    $chk = $conn->prepare("SHOW TABLES LIKE ?");
    $chk->execute([$table]);
    if (!$chk->fetchColumn()) continue;

    $rows = $conn->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
    if (empty($rows)) continue;

    $cols    = array_keys($rows[0]);
    $colList = implode(', ', array_map(fn($c) => "`$c`", $cols));

    $lines[] = "-- Table: $table (" . count($rows) . " rows)";
    $lines[] = "TRUNCATE TABLE `$table`;";
    foreach ($rows as $row) {
        $vals    = implode(', ', array_map('quote_val', array_values($row)));
        $lines[] = "INSERT INTO `$table` ($colList) VALUES ($vals);";
    }
    $lines[] = '';
}

$lines[] = 'SET FOREIGN_KEY_CHECKS=1;';

$sqlOutput = implode("\n", $lines);

// Discard anything buffered so far (config.php ob_start output, JSON headers, etc.)
while (ob_get_level() > 0) { ob_end_clean(); }

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="qlba_data_' . date('Ymd_His') . '.sql"');
header('Content-Length: ' . strlen($sqlOutput));
echo $sqlOutput;
