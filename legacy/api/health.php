<?php
/**
 * Health-check / diagnostic endpoint — no auth required.
 * GET api/health.php
 */
require_once 'config.php';

$checks = [];

// 1. DB connection
$checks['db_connection'] = 'ok';

// 2. Required tables
$required = ['users', 'students', 'meal_attendance', 'daily_menu', 'ingredients',
             'suppliers', 'role_permissions', 'meal_registration_history', 'php_sessions'];
$missing = [];
foreach ($required as $t) {
    $s = $conn->prepare("SHOW TABLES LIKE ?");
    $s->execute([$t]);
    if (!$s->fetchColumn()) $missing[] = $t;
}
$checks['tables_missing'] = $missing;
$checks['tables_ok'] = empty($missing);

// 3. Write test
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS _healthcheck_tmp (id INT PRIMARY KEY AUTO_INCREMENT, ts TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $conn->exec("INSERT INTO _healthcheck_tmp () VALUES ()");
    $conn->exec("DROP TABLE _healthcheck_tmp");
    $checks['write_test'] = 'ok';
} catch (Exception $e) {
    $checks['write_test'] = 'FAIL: ' . $e->getMessage();
}

// 4. Session
require_once 'auth.php';
start_session_if_needed();
$checks['session_id']   = session_id();
$checks['session_role'] = current_role() ?: '(not logged in)';

// 5. DB env vars (mask password)
$checks['db_host'] = getenv('DB_HOST') ?: 'localhost (default)';
$checks['db_name'] = getenv('DB_NAME') ?: 'meal_db (default)';
$checks['db_user'] = getenv('DB_USER') ?: 'root (default)';
$checks['db_pass'] = getenv('DB_PASS') !== false ? (getenv('DB_PASS') === '' ? '(empty)' : '***') : '(not set)';

// 6. Row counts
foreach (['meal_attendance', 'users', 'students', 'php_sessions'] as $t) {
    try {
        $checks["{$t}_rows"] = (int)$conn->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    } catch (Exception $e) {
        $checks["{$t}_rows"] = 'ERROR: ' . $e->getMessage();
    }
}

// 7. Session handler type
$checks['session_handler'] = ini_get('session.save_handler') ?: 'files';
$checks['session_lifetime_s'] = (int)ini_get('session.gc_maxlifetime');

echo json_encode(['status' => 'ok', 'checks' => $checks, 'time' => date('Y-m-d H:i:s')], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
