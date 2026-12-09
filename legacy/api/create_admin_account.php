<?php
/**
 * create_admin_account.php
 *
 * Safe helper to create or reset an Admin account locally.
 * Usage (CLI): php create_admin_account.php admin@example.com StrongPass123
 * Usage (HTTP GET): /api/create_admin_account.php?email=admin%40example.com&password=StrongPass123
 *
 * Note: This endpoint is intentionally simple and should only be used on a local/dev environment.
 */

require_once __DIR__ . '/config.php';

// Accept from CLI or GET/POST
$email = '';
$password = '';
if (php_sapi_name() === 'cli') {
    global $argv;
    $email = $argv[1] ?? '';
    $password = $argv[2] ?? '';
} else {
    $email = trim($_REQUEST['email'] ?? '');
    $password = $_REQUEST['password'] ?? '';
}

if ($email === '' || $password === '') {
    $msg = "Usage: php create_admin_account.php email@example.com StrongPass123\nOr call via HTTP: /api/create_admin_account.php?email=...&password=...\n";
    if (php_sapi_name() === 'cli') {
        echo $msg;
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $msg;
    }
    exit(1);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Content-Type: text/plain; charset=utf-8');
    echo "Invalid email format\n";
    exit(1);
}

try {
    // Check for existing user
    $stmt = $conn->prepare("SELECT id, role FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $pwd_hash = password_hash($password, PASSWORD_BCRYPT);

    if (!$user) {
        $ins = $conn->prepare("INSERT INTO users (email, password, role, is_approved, is_blocked, name) VALUES (?, ?, 'admin', 1, 0, ?)");
        $name = 'Administrator';
        $ins->execute([$email, $pwd_hash, $name]);
        $newId = $conn->lastInsertId();
        $out = "Created admin account: id={$newId}, email={$email}\n";
    } else {
        // Update role to admin and reset password, approve and unblock
        $update = $conn->prepare("UPDATE users SET password = ?, role = 'admin', is_approved = 1, is_blocked = 0 WHERE id = ?");
        $update->execute([$pwd_hash, $user['id']]);
        $out = "Updated existing user id={$user['id']} to admin and reset password for {$email}\n";
    }

    if (php_sapi_name() === 'cli') {
        echo $out;
        echo "Login with: email={$email} password={$password}\n";
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $out;
        echo "Login with: email={$email} password={$password}\n";
    }
    exit(0);
} catch (PDOException $e) {
    if (php_sapi_name() === 'cli') {
        echo "Database error: " . $e->getMessage() . "\n";
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo "Database error: " . $e->getMessage();
    }
    exit(1);
}

?>
