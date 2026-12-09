<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';
start_session_if_needed();
header('Content-Type: application/json; charset=utf-8');

if (!defined('LOGIN_MAX_ATTEMPTS'))   define('LOGIN_MAX_ATTEMPTS',   5);
if (!defined('LOGIN_LOCK_MINUTES'))   define('LOGIN_LOCK_MINUTES',   15);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Invalid request method', 'error', 405);
}

$email    = trim($_POST['email']    ?? '');
$password =      $_POST['password'] ?? '';

if ($email === '' || $password === '') {
    json_error('Email và mật khẩu là bắt buộc.', 'error', 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_error('Định dạng email không hợp lệ.', 'error', 400);
}
if (strlen($password) < 6) {
    json_error('Mật khẩu phải dài tối thiểu 6 ký tự.', 'error', 400);
}

try {
    $hasPassword = table_column_exists($conn, 'users', 'password');
    $hasPasswordHash = table_column_exists($conn, 'users', 'password_hash');
    $hasApproved = table_column_exists($conn, 'users', 'is_approved');
    $hasBlocked = table_column_exists($conn, 'users', 'is_blocked');
    $hasFailedAttempts = table_column_exists($conn, 'users', 'login_failed_attempts');
    $hasLockUntil = table_column_exists($conn, 'users', 'login_lock_until');
    $hasRole  = table_column_exists($conn, 'users', 'role');
    $hasEmail = table_column_exists($conn, 'users', 'email');

    if (!$hasEmail) {
        json_error('Cấu hình cơ sở dữ liệu chưa đầy đủ. Vui lòng liên hệ quản trị viên.', 'error', 503);
    }

    $stmt = $conn->prepare(
        "SELECT id,
                " . ($hasPassword ? 'password' : 'NULL AS password') . ",
                " . ($hasPasswordHash ? 'password_hash' : 'NULL AS password_hash') . ",
                " . ($hasRole ? 'role' : "'employee' AS role") . ",
                " . ($hasApproved ? 'is_approved' : '1 AS is_approved') . ",
                " . ($hasBlocked ? 'is_blocked' : '0 AS is_blocked') . ",
                " . ($hasFailedAttempts ? 'login_failed_attempts' : '0 AS login_failed_attempts') . ",
                " . ($hasLockUntil ? 'login_lock_until' : 'NULL AS login_lock_until') . "
         FROM users WHERE email = ? LIMIT 1"
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        json_error('Email hoặc mật khẩu không đúng.', 'error', 401);
    }

    // --- Kiểm tra khóa tài khoản ---
    if ($hasLockUntil && !empty($user['login_lock_until'])) {
        $lockUntil = date_create((string)$user['login_lock_until']);
        if ($lockUntil instanceof DateTimeInterface && new DateTime() < $lockUntil) {
            $remaining        = $lockUntil->getTimestamp() - time();
            $remainingMinutes = (int) max(1, ceil($remaining / 60));
            json_error("Tài khoản bị khóa. Vui lòng thử lại sau {$remainingMinutes} phút.", 'error', 429);
        }
        // Hết thời gian khóa → reset
        if ($hasFailedAttempts || $hasLockUntil) {
            $updates = [];
            if ($hasFailedAttempts) {
                $updates[] = 'login_failed_attempts = 0';
            }
            if ($hasLockUntil) {
                $updates[] = 'login_lock_until = NULL';
            }
            if (!empty($updates)) {
                $conn->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?")
                     ->execute([$user['id']]);
            }
        }
        $user['login_failed_attempts'] = 0;
        $user['login_lock_until']      = null;
    }

    // --- Xác minh mật khẩu ---
    // Hàm kiểm tra bcrypt: đúng 60 ký tự và bắt đầu bằng $2
    $isBcrypt = static function ($s) {
        return is_string($s) && strlen($s) === 60 && strpos($s, '$2') === 0;
    };

    $storedPwd     = (string)($user['password']      ?? '');
    $storedPwdHash = (string)($user['password_hash'] ?? '');

    $passwordOk   = false;
    $needsUpgrade = false;

    if ($isBcrypt($storedPwd)) {
        $passwordOk = password_verify($password, $storedPwd);
    } elseif ($isBcrypt($storedPwdHash)) {
        $passwordOk = password_verify($password, $storedPwdHash);
    } else {
        // Plain-text cũ (dữ liệu seed)
        $plain      = $storedPwd !== '' ? $storedPwd : $storedPwdHash;
        $passwordOk = hash_equals($plain, $password);
        if ($passwordOk) $needsUpgrade = true;
    }

    if (!$passwordOk) {
        $failedAttempts = ((int)($user['login_failed_attempts'] ?? 0)) + 1;

        if ($hasFailedAttempts || $hasLockUntil) {
            if ($failedAttempts >= LOGIN_MAX_ATTEMPTS) {
                $updates = [];
                $params = [];
                if ($hasFailedAttempts) {
                    $updates[] = 'login_failed_attempts = ?';
                    $params[] = $failedAttempts;
                }
                if ($hasLockUntil) {
                    $updates[] = 'login_lock_until = ?';
                    $params[] = date('Y-m-d H:i:s', strtotime('+' . LOGIN_LOCK_MINUTES . ' minutes'));
                }
                if (!empty($updates)) {
                    $params[] = $user['id'];
                    $conn->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?")
                         ->execute($params);
                }
                json_error("Sai mật khẩu quá " . LOGIN_MAX_ATTEMPTS . " lần. Tài khoản bị khóa " . LOGIN_LOCK_MINUTES . " phút.", 'error', 429);
            }

            if ($hasFailedAttempts) {
                $conn->prepare("UPDATE users SET login_failed_attempts = ? WHERE id = ?")
                     ->execute([$failedAttempts, $user['id']]);
            }
        }

        if ($hasFailedAttempts) {
            $remainingTries = LOGIN_MAX_ATTEMPTS - $failedAttempts;
            json_error("Email hoặc mật khẩu không đúng. Còn {$remainingTries} lần thử.", 'error', 401);
        }

        json_error("Email hoặc mật khẩu không đúng.", 'error', 401);
    }

    // Nâng cấp plain-text lên bcrypt (chỉ khi cần)
    if ($needsUpgrade) {
        $conn->prepare("UPDATE users SET password = ? WHERE id = ?")
             ->execute([password_hash($password, PASSWORD_BCRYPT), $user['id']]);
    }

    // --- Kiểm tra trạng thái tài khoản ---
    if (intval($user['is_blocked']) === 1) {
        json_error('Tài khoản đã bị khóa. Liên hệ quản trị viên.', 'error', 403);
    }
    if (intval($user['is_approved']) === 0) {
        json_error('Tài khoản đang chờ duyệt.', 'error', 403);
    }

    // --- Kiểm tra role ---
    $normalizedRole = normalize_role((string)($user['role'] ?? ''));

    if ($normalizedRole === 'admin') {
        json_error('Email hoặc mật khẩu không đúng.', 'error', 401);
    }
    
    if ($normalizedRole === null) {
        $normalizedRole = 'employee';
    }

    // --- Tạo session ---
    session_regenerate_id(true);
    $_SESSION['user_id']   = $user['id'];
    $_SESSION['email']     = $email;
    $_SESSION['role']      = $normalizedRole;
    $_SESSION['logged_in'] = true;

    // Ensure employee profile exists
    if ($normalizedRole === 'employee') {
        ensure_employee_profile_exists($conn, intval($user['id']), $email);
    }

    // Reset failed attempts
    if ($hasFailedAttempts || $hasLockUntil) {
        $updates = [];
        if ($hasFailedAttempts) {
            $updates[] = 'login_failed_attempts = 0';
        }
        if ($hasLockUntil) {
            $updates[] = 'login_lock_until = NULL';
        }
        if (!empty($updates)) {
            $conn->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?")
                 ->execute([$user['id']]);
        }
    }

    echo json_encode([
        'status'       => 'success',
        'message'      => 'Đăng nhập thành công',
        'role'         => $normalizedRole,
        'redirect_url' => $normalizedRole . '_dashboard.html',
    ]);

} catch (PDOException $e) {
    error_log('Login PDO error: ' . $e->getMessage());
    json_error('Lỗi hệ thống. Vui lòng thử lại.', 'error', 500);
} catch (Exception $e) {
    error_log('Login error: ' . $e->getMessage());
    json_error('Lỗi hệ thống. Vui lòng thử lại.', 'error', 500);
}
?>