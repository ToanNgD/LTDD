<?php
ob_start();

// Catch fatal errors and return valid JSON instead of empty response
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true)) {
        ob_end_clean();
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
    } else {
        ob_end_flush();
    }
});

// Configure session to work across entire domain
ini_set('session.cookie_path', '/');
ini_set('session.cookie_domain', '');
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.gc_maxlifetime', 7200);
ini_set('session.cookie_lifetime', 7200);

date_default_timezone_set('Asia/Ho_Chi_Minh');

// Load environment variables from .env file (optional)
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '#') === 0) continue; // Skip comments
        if (strpos($line, '=') === false) continue;
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if (!getenv($key)) {
            putenv("$key=$value");
        }
    }
}

// Only set CORS headers if making real cross-origin requests
// For now, rely on same-origin requests
// header("Access-Control-Allow-Origin: *");

header("Content-Type: application/json; charset=UTF-8");
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

define('MEAL_COST', 60000); // ₫60,000 per meal

$host = getenv('DB_HOST') ?: "localhost";
$db_name = getenv('DB_NAME') ?: "meal_db";
$username = getenv('DB_USER') ?: "root";
$password = getenv('DB_PASS') ?: "";

// Keep constants for backward compatibility with endpoints that still rely on them.
if (!defined('DB_HOST')) define('DB_HOST', $host);
if (!defined('DB_NAME')) define('DB_NAME', $db_name);
if (!defined('DB_USER')) define('DB_USER', $username);
if (!defined('DB_PASSWORD')) define('DB_PASSWORD', $password);

try {
    $dsnCandidates = [];

    // Support Cloud Run + Cloud SQL Unix socket path: /cloudsql/PROJECT:REGION:INSTANCE
    if (strpos($host, '/cloudsql/') === 0) {
        $dsnCandidates[] = "mysql:unix_socket=$host;dbname=$db_name;charset=utf8mb4";
        if ($db_name !== 'meal_db') {
            $dsnCandidates[] = "mysql:unix_socket=$host;dbname=meal_db;charset=utf8mb4";
        }
    } else {
        $dsnCandidates[] = "mysql:host=$host;dbname=$db_name;charset=utf8mb4";
        if ($db_name !== 'meal_db') {
            $dsnCandidates[] = "mysql:host=$host;dbname=meal_db;charset=utf8mb4";
        }
    }

    $lastException = null;
    foreach ($dsnCandidates as $dsn) {
        try {
            $conn = new PDO($dsn, $username, $password);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            break;
        } catch (PDOException $ex) {
            $lastException = $ex;
        }
    }

    if (!isset($conn) || !$conn) {
        if ($lastException && strpos($lastException->getMessage(), 'Unknown database') !== false) {
            $bootstrapConn = new PDO("mysql:host=$host;charset=utf8mb4", $username, $password);
            $bootstrapConn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $bootstrapConn->exec("CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $conn = new PDO("mysql:host=$host;dbname=$db_name;charset=utf8mb4", $username, $password);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } else {
            throw $lastException ?: new PDOException('Unknown database connection error');
        }
    }
} catch(PDOException $exception) {
    echo json_encode(["status" => "error", "message" => "Connection error: " . $exception->getMessage()]);
    exit();
}

// ── Database-backed PHP sessions ────────────────────────────────────────────
// Prevents session loss on stateless environments (Cloud Run, multi-instance).
// Falls back to default file sessions if table creation fails.
(function (PDO $db) {
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS php_sessions (
            session_id  VARCHAR(128) NOT NULL PRIMARY KEY,
            data        MEDIUMTEXT   NOT NULL DEFAULT '',
            updated_at  INT UNSIGNED NOT NULL DEFAULT 0,
            INDEX idx_updated (updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Exception $e) {
        return; // table creation failed — fall back to file sessions
    }

    $handler = new class($db) implements SessionHandlerInterface {
        private PDO $db;
        public function __construct(PDO $db) { $this->db = $db; }
        public function open($path, $name): bool  { return true; }
        public function close(): bool             { return true; }
        public function read($id): string {
            try {
                $s = $this->db->prepare("SELECT data FROM php_sessions WHERE session_id = ? AND updated_at > ?");
                $s->execute([$id, time() - (int)ini_get('session.gc_maxlifetime')]);
                return (string)($s->fetchColumn() ?: '');
            } catch (Exception $e) { return ''; }
        }
        public function write($id, $data): bool {
            try {
                $this->db->prepare(
                    "INSERT INTO php_sessions (session_id, data, updated_at) VALUES (?,?,?)
                     ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = VALUES(updated_at)"
                )->execute([$id, $data, time()]);
                return true;
            } catch (Exception $e) { return false; }
        }
        public function destroy($id): bool {
            try {
                $this->db->prepare("DELETE FROM php_sessions WHERE session_id = ?")->execute([$id]);
                return true;
            } catch (Exception $e) { return false; }
        }
        public function gc($max_lifetime): int|false {
            try {
                $s = $this->db->prepare("DELETE FROM php_sessions WHERE updated_at < ?");
                $s->execute([time() - $max_lifetime]);
                return $s->rowCount();
            } catch (Exception $e) { return false; }
        }
    };

    session_set_save_handler($handler, true);
})($conn);
// ────────────────────────────────────────────────────────────────────────────

function split_sql_statements(string $sql): array {
    $lines = preg_split('/\R/', $sql);
    $statements = [];
    $buffer = '';
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strpos($trimmed, '--') === 0) {
            continue;
        }
        if (strpos($trimmed, '/*') === 0) {
            continue;
        }
        $buffer .= $line . "\n";
        if (substr(rtrim($line), -1) === ';') {
            $statements[] = trim($buffer);
            $buffer = '';
        }
    }
    if (trim($buffer) !== '') {
        $statements[] = trim($buffer);
    }
    return $statements;
}

function ensure_schema_loaded(PDO $conn): void {
    try {
        $requiredTables = ['users', 'students', 'meal_attendance', 'daily_menu'];
        $missing = false;
        foreach ($requiredTables as $table) {
            $stmt = $conn->prepare("SHOW TABLES LIKE ?");
            $stmt->execute([$table]);
            if (!$stmt->fetchColumn()) {
                $missing = true;
                break;
            }
        }
        if (!$missing) {
            return;
        }

        $sqlFile = __DIR__ . '/../database/db_full_setup.sql';
        if (!is_file($sqlFile)) {
            return;
        }

        $sql = file_get_contents($sqlFile);
        if ($sql === false || trim($sql) === '') {
            return;
        }

        $statements = split_sql_statements($sql);
        foreach ($statements as $statement) {
            $conn->exec($statement);
        }
    } catch (Exception $e) {
        logError('Auto schema load failed', ['error' => $e->getMessage()]);
    }
}

ensure_schema_loaded($conn);

function table_column_exists(PDO $conn, string $table, string $column): bool {
    try {
        $stmt = $conn->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $stmt->execute([$column]);
        return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return false;
    }
}

function ensure_users_schema(PDO $conn): void {
    try {
        $tableCheck = $conn->query("SHOW TABLES LIKE 'users'");
        if (!$tableCheck || !$tableCheck->fetchColumn()) {
            return;
        }

        $hasPassword = table_column_exists($conn, 'users', 'password');
        $hasPasswordHash = table_column_exists($conn, 'users', 'password_hash');
        $hasApproved = table_column_exists($conn, 'users', 'is_approved');
        $hasBlocked = table_column_exists($conn, 'users', 'is_blocked');
        $hasName = table_column_exists($conn, 'users', 'name');

        if (!$hasPassword) {
            $conn->exec("ALTER TABLE users ADD COLUMN password VARCHAR(255) NULL");
        }
        if ($hasPasswordHash) {
            $conn->exec("UPDATE users SET password = password_hash WHERE password IS NULL OR password = ''");
        }

        if (!$hasApproved) {
            $conn->exec("ALTER TABLE users ADD COLUMN is_approved TINYINT(1) NOT NULL DEFAULT 1");
        } else {
            $conn->exec("UPDATE users SET is_approved = 1 WHERE is_approved IS NULL");
        }

        if (!$hasBlocked) {
            $conn->exec("ALTER TABLE users ADD COLUMN is_blocked TINYINT(1) NOT NULL DEFAULT 0");
        } else {
            $conn->exec("UPDATE users SET is_blocked = 0 WHERE is_blocked IS NULL");
        }

        if (!$hasName) {
            $conn->exec("ALTER TABLE users ADD COLUMN name VARCHAR(150) NULL");
        }

        $hasLoginFailed = table_column_exists($conn, 'users', 'login_failed_attempts');
        $hasLoginLock = table_column_exists($conn, 'users', 'login_lock_until');

        if (!$hasLoginFailed) {
            $conn->exec("ALTER TABLE users ADD COLUMN login_failed_attempts INT NOT NULL DEFAULT 0");
        }
        if (!$hasLoginLock) {
            $conn->exec("ALTER TABLE users ADD COLUMN login_lock_until DATETIME NULL");
        }
    } catch (Exception $e) {
        logError('Ensure users schema failed', ['error' => $e->getMessage()]);
    }
}

ensure_users_schema($conn);

function ensure_students_table(PDO $conn): void {
    try {
        $stmt = $conn->prepare("SHOW TABLES LIKE 'students'");
        $stmt->execute();
        if ($stmt->fetchColumn()) {
            return;
        }

        $conn->exec("CREATE TABLE IF NOT EXISTS students (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL UNIQUE,
            full_name VARCHAR(150) DEFAULT '',
            student_id_no VARCHAR(50) DEFAULT '',
            registration_no VARCHAR(50) DEFAULT '',
            department VARCHAR(150) DEFAULT '',
            hall_name VARCHAR(150) DEFAULT '',
            father_name VARCHAR(150) DEFAULT '',
            mother_name VARCHAR(150) DEFAULT '',
            phone VARCHAR(30) DEFAULT '',
            present_address TEXT,
            permanent_address TEXT,
            dob DATE NULL,
            blood_group VARCHAR(20) DEFAULT '',
            gender VARCHAR(20) DEFAULT '',
            nid_no VARCHAR(50) DEFAULT '',
            birth_certificate_no VARCHAR(50) DEFAULT '',
            photo_path VARCHAR(255) NULL,
            id_card_path VARCHAR(255) NULL,
            wallet_balance DECIMAL(15,2) DEFAULT 0,
            employee_type VARCHAR(50) DEFAULT 'production',
            subsidy_rate DECIMAL(5,2) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $conn->exec("CREATE INDEX idx_students_user_id ON students(user_id)");
        $conn->exec("CREATE INDEX idx_students_student_id_no ON students(student_id_no)");
    } catch (Exception $e) {
        logError('Ensure students table failed', ['error' => $e->getMessage()]);
    }
}

ensure_students_table($conn);

function ensure_face_data_table(PDO $conn): void {
    try {
        $stmt = $conn->prepare("SHOW TABLES LIKE 'user_face_data'");
        $stmt->execute();
        if ($stmt->fetchColumn()) {
            return;
        }

        $conn->exec("CREATE TABLE IF NOT EXISTS user_face_data (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL UNIQUE,
            face_encodings LONGTEXT NOT NULL COMMENT 'JSON array of face descriptors',
            sample_images LONGTEXT NULL COMMENT 'JSON array of sample image paths',
            registered_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Exception $e) {
        logError('Ensure face data table failed', ['error' => $e->getMessage()]);
    }
}

ensure_face_data_table($conn);

function ensure_registration_history_table(PDO $conn): void {
    try {
        $conn->exec("CREATE TABLE IF NOT EXISTS meal_registration_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            meal_date DATE NOT NULL,
            action VARCHAR(50) NOT NULL,
            previous_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NULL,
            reason TEXT NULL,
            meal_type VARCHAR(20) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_date (user_id, meal_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Add meal_type to existing tables that predate this column
        if (!table_column_exists($conn, 'meal_registration_history', 'meal_type')) {
            $conn->exec("ALTER TABLE meal_registration_history ADD COLUMN meal_type VARCHAR(20) NULL");
        }
    } catch (Exception $e) {
        logError('Ensure meal_registration_history table failed', ['error' => $e->getMessage()]);
    }
}

ensure_registration_history_table($conn);

function ensure_meal_attendance_table(PDO $conn): void {
    try {
        $conn->exec("CREATE TABLE IF NOT EXISTS meal_attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            meal_date DATE NOT NULL,
            meal_type ENUM('lunch','dinner','both') DEFAULT 'lunch',
            is_active TINYINT(1) NOT NULL DEFAULT 0,
            status ENUM('registered','checked_in','no_show','cancelled') DEFAULT 'registered',
            registration_time DATETIME NULL,
            cancel_time DATETIME NULL,
            check_in_time DATETIME NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user_date (user_id, meal_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Exception $e) {
        logError('Ensure meal_attendance table failed', ['error' => $e->getMessage()]);
    }
}

ensure_meal_attendance_table($conn);

function ensure_default_admin(PDO $conn): void {
    try {
        $email = getenv('QLBA_BOOTSTRAP_ADMIN_EMAIL') ?: '';
        $password = getenv('QLBA_BOOTSTRAP_ADMIN_PASSWORD') ?: '';
        if ($email === '' || $password === '') return;

        $stmt = $conn->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
        if ((int)$stmt->fetchColumn() > 0) return;

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $conn->prepare(
            "INSERT INTO users (email, password, password_hash, role, is_approved, is_blocked, name)
             VALUES (?, ?, ?, 'admin', 1, 0, 'Administrator')"
        )->execute([$email, $hash, $hash]);
    } catch (Exception $e) {
        logError('ensure_default_admin failed', ['error' => $e->getMessage()]);
    }
}

ensure_default_admin($conn);

/**
 * Helper: Validate required input fields
 * @param array $data - Input data array
 * @param array $required_fields - Array of field names that must be present
 * @throws Exception if any required field is missing or empty
 */
function validateInput($data, $required_fields) {
    foreach ($required_fields as $field) {
        if (!isset($data[$field]) || (is_string($data[$field]) && empty(trim($data[$field])))) {
            throw new Exception("Missing or empty required field: $field");
        }
    }
}

/**
 * Helper: Log errors to file
 * @param string $message - Error message
 * @param array $context - Additional context data
 * @return bool - True if logged successfully
 */
function logError($message, $context = []) {
    $log_dir = __DIR__ . '/../logs';
    
    // Create logs directory if it doesn't exist
    if (!is_dir($log_dir)) {
        @mkdir($log_dir, 0777, true);
    }
    
    $log_file = $log_dir . '/api_errors.log';
    $timestamp = date('Y-m-d H:i:s');
    $context_str = !empty($context) ? ' | ' . json_encode($context, JSON_UNESCAPED_UNICODE) : '';
    $log_line = "[$timestamp] $message$context_str\n";
    
    return error_log($log_line, 3, $log_file);
}

/**
 * Helper: Send JSON response and exit
 * @param string $status - 'success' or 'error'
 * @param string $message - Message text
 * @param array $data - Additional data to include in response
 */
function sendResponse($status, $message, $data = []) {
    $response = [
        "status" => $status,
        "message" => $message
    ];
    
    if (!empty($data)) {
        $response = array_merge($response, $data);
    }
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit();
}

/**
 * Helper: Safe database query execution with error handling
 * @param PDO $conn - Database connection
 * @param string $sql - SQL query
 * @param array $params - Parameters for prepared statement
 * @return PDOStatement
 * @throws Exception on query error
 */
function executeQuery($conn, $sql, $params = []) {
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    } catch (PDOException $e) {
        logError("Database query failed", [
            "sql" => $sql,
            "error" => $e->getMessage(),
            "code" => $e->getCode()
        ]);
        throw new Exception("Database operation failed. Please try again.");
    }
}