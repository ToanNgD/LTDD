<?php
ob_start();
ini_set('display_errors', '0');
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');

const OTP_TTL_MINUTES = 15;
const OTP_RESEND_COOLDOWN_SECONDS = 60;

function load_smtp_settings(): array {
    $settings = [
        'host' => trim((string)getenv('SMTP_HOST')),
        'port' => (int)(getenv('SMTP_PORT') ?: 0),
        'username' => trim((string)getenv('SMTP_USERNAME')),
        'password' => (string)getenv('SMTP_PASSWORD'),
        'encryption' => strtolower(trim((string)getenv('SMTP_ENCRYPTION'))), // ssl | tls | none
        'from_email' => trim((string)getenv('SMTP_FROM_EMAIL')),
        'from_name' => trim((string)getenv('SMTP_FROM_NAME')),
    ];

    $configPath = dirname(__DIR__) . '/smtp_config.php';
    if (is_file($configPath)) {
        $fileSettings = require $configPath;
        if (is_array($fileSettings)) {
            $settings['host'] = $settings['host'] !== '' ? $settings['host'] : trim((string)($fileSettings['host'] ?? ''));
            $settings['port'] = $settings['port'] > 0 ? $settings['port'] : (int)($fileSettings['port'] ?? 0);
            $settings['username'] = $settings['username'] !== '' ? $settings['username'] : trim((string)($fileSettings['username'] ?? ''));
            $settings['password'] = $settings['password'] !== '' ? $settings['password'] : (string)($fileSettings['password'] ?? '');
            $settings['encryption'] = $settings['encryption'] !== '' ? $settings['encryption'] : strtolower(trim((string)($fileSettings['encryption'] ?? '')));
            $settings['from_email'] = $settings['from_email'] !== '' ? $settings['from_email'] : trim((string)($fileSettings['from_email'] ?? ''));
            $settings['from_name'] = $settings['from_name'] !== '' ? $settings['from_name'] : trim((string)($fileSettings['from_name'] ?? ''));
        }
    }

    return $settings;
}

function ensure_reset_token_schema(PDO $conn): void {
    $conn->exec("CREATE TABLE IF NOT EXISTS password_reset_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        email VARCHAR(255) NOT NULL,
        reset_code VARCHAR(10) NOT NULL,
        expires_at DATETIME NOT NULL,
        used TINYINT(1) NOT NULL DEFAULT 0,
        failed_attempts INT NOT NULL DEFAULT 0,
        requested_ip VARCHAR(45) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user_used (user_id, used),
        INDEX idx_email_used (email, used),
        INDEX idx_code_used (reset_code, used)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    if (!table_column_exists($conn, 'password_reset_tokens', 'failed_attempts')) {
        $conn->exec("ALTER TABLE password_reset_tokens ADD COLUMN failed_attempts INT NOT NULL DEFAULT 0 AFTER used");
    }
    if (!table_column_exists($conn, 'password_reset_tokens', 'requested_ip')) {
        $conn->exec("ALTER TABLE password_reset_tokens ADD COLUMN requested_ip VARCHAR(45) NULL AFTER failed_attempts");
    }
}

function get_client_ip(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ip = is_string($ip) ? trim($ip) : '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function read_email_input(): string {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw ?: '', true);
    if (is_array($json) && isset($json['email'])) {
        return trim((string)$json['email']);
    }
    if (isset($_POST['email'])) {
        return trim((string)$_POST['email']);
    }
    return '';
}

function send_reset_mail(string $email, string $subject, string $html, string $fromName, string $fromEmail): bool {
    $smtp = load_smtp_settings();
    $smtpHost = $smtp['host'];
    $smtpPort = (int)$smtp['port'];
    $smtpUser = $smtp['username'];
    $smtpPass = $smtp['password'];
    $smtpEncryption = $smtp['encryption'];

    if ($smtpHost !== '' && $smtpPort > 0 && $smtpUser !== '' && $smtpPass !== '') {
        $result = send_via_smtp(
            $smtpHost,
            $smtpPort,
            $smtpUser,
            $smtpPass,
            $smtpEncryption,
            $fromEmail,
            $fromName,
            $email,
            $subject,
            $html
        );
        if ($result) {
            error_log("Email sent via SMTP to {$email}");
        } else {
            error_log("SMTP sending failed for {$email}");
        }
        return $result;
    }

    // Fallback to PHP's built-in mail() function for local development
    error_log("SMTP not configured. Using PHP mail() function for {$email}");
    
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8\r\n";
    $headers .= "From: {$fromName} <{$fromEmail}>\r\n";
    $headers .= "Reply-To: {$fromEmail}\r\n";
    
    $result = (bool)@mail($email, $subject, $html, $headers);
    
    if ($result) {
        error_log("Email sent via PHP mail() to {$email}");
    } else {
        error_log("PHP mail() failed for {$email}. Check php.ini [mail] section.");
    }
    
    return $result;
}

function smtp_read_response($socket): string {
    $response = '';
    while (!feof($socket)) {
        $line = fgets($socket, 515);
        if ($line === false) {
            break;
        }
        $response .= $line;
        // SMTP multiline responses have '-' at position 4. End line has space.
        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }
    return $response;
}

function smtp_expect($socket, array $okCodes): bool {
    $resp = smtp_read_response($socket);
    if ($resp === '') {
        return false;
    }
    $code = (int)substr($resp, 0, 3);
    return in_array($code, $okCodes, true);
}

function smtp_cmd($socket, string $command, array $okCodes): bool {
    fwrite($socket, $command . "\r\n");
    return smtp_expect($socket, $okCodes);
}

function send_via_smtp(
    string $host,
    int $port,
    string $username,
    string $password,
    string $encryption,
    string $fromEmail,
    string $fromName,
    string $toEmail,
    string $subject,
    string $htmlBody
): bool {
    $timeout = 20;
    $transportHost = ($encryption === 'ssl') ? ('ssl://' . $host) : $host;
    $socket = @stream_socket_client($transportHost . ':' . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
    if (!$socket) {
        error_log("SMTP connect failed: {$errno} {$errstr}");
        return false;
    }

    stream_set_timeout($socket, $timeout);

    if (!smtp_expect($socket, [220])) {
        fclose($socket);
        return false;
    }

    $localHost = $_SERVER['SERVER_NAME'] ?? 'localhost';
    if (!smtp_cmd($socket, 'EHLO ' . $localHost, [250])) {
        if (!smtp_cmd($socket, 'HELO ' . $localHost, [250])) {
            fclose($socket);
            return false;
        }
    }

    if ($encryption === 'tls') {
        if (!smtp_cmd($socket, 'STARTTLS', [220])) {
            fclose($socket);
            return false;
        }
        if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($socket);
            return false;
        }
        if (!smtp_cmd($socket, 'EHLO ' . $localHost, [250])) {
            fclose($socket);
            return false;
        }
    }

    if (!smtp_cmd($socket, 'AUTH LOGIN', [334])) {
        fclose($socket);
        return false;
    }
    if (!smtp_cmd($socket, base64_encode($username), [334])) {
        fclose($socket);
        return false;
    }
    if (!smtp_cmd($socket, base64_encode($password), [235])) {
        fclose($socket);
        return false;
    }

    if (!smtp_cmd($socket, 'MAIL FROM:<' . $fromEmail . '>', [250])) {
        fclose($socket);
        return false;
    }
    if (!smtp_cmd($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251])) {
        fclose($socket);
        return false;
    }
    if (!smtp_cmd($socket, 'DATA', [354])) {
        fclose($socket);
        return false;
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $safeFromName = preg_replace('/[\r\n]+/', ' ', $fromName);
    $headers = [];
    $headers[] = 'Date: ' . date('r');
    $headers[] = 'From: ' . $safeFromName . ' <' . $fromEmail . '>';
    $headers[] = 'To: <' . $toEmail . '>';
    $headers[] = 'Subject: ' . $encodedSubject;
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-Type: text/html; charset=UTF-8';
    $headers[] = 'Content-Transfer-Encoding: 8bit';

    $data = implode("\r\n", $headers) . "\r\n\r\n" . $htmlBody . "\r\n.";
    fwrite($socket, $data . "\r\n");

    if (!smtp_expect($socket, [250])) {
        fclose($socket);
        return false;
    }

    smtp_cmd($socket, 'QUIT', [221]);
    fclose($socket);
    return true;
}

function is_local_environment(): bool {
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    return $host === 'localhost'
        || str_starts_with($host, 'localhost:')
        || str_starts_with($host, '127.0.0.1')
        || str_starts_with($host, '::1');
}

$email = read_email_input();

$smtp = load_smtp_settings();

$appName = 'Hệ thống quản lý Bếp ăn CPC1';
$fromEmail = trim((string)($smtp['from_email'] ?? '')) ?: 'no-reply@cpc1.local';
$fromName = trim((string)($smtp['from_name'] ?? '')) ?: 'CPC1 Meal System';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseUrl = $scheme . '://' . $host;

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    ob_end_clean(); echo json_encode(['status' => 'error', 'message' => 'Email khong hop le.']);
    exit;
}

try {
    ensure_reset_token_schema($conn);

    $stmt = $conn->prepare('SELECT id, is_blocked FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        $subject = 'Huong dan dat lai mat khau - ' . $appName;
        $html = "<html><body><p>Neu email ton tai trong he thong, ma dat lai mat khau se duoc gui.</p></body></html>";
        send_reset_mail($email, $subject, $html, $fromName, $fromEmail);

        echo json_encode(['status' => 'success', 'message' => 'Neu email ton tai, ma dat lai se duoc gui.']);
        exit;
    }

    if (intval($user['is_blocked']) === 1) {
        echo json_encode(['status' => 'error', 'message' => 'Tài khoản đã bị khóa. Liên hệ quản trị viên.']);
        exit;
    }

    // Resend cooldown: avoid spamming OTP requests.
    $activeStmt = $conn->prepare('SELECT id, created_at FROM password_reset_tokens WHERE user_id = ? AND used = 0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1');
    $activeStmt->execute([$user['id']]);
    $active = $activeStmt->fetch(PDO::FETCH_ASSOC);
    if ($active && isset($active['created_at'])) {
        $elapsed = time() - strtotime((string)$active['created_at']);
        if ($elapsed < OTP_RESEND_COOLDOWN_SECONDS) {
            $wait = OTP_RESEND_COOLDOWN_SECONDS - $elapsed;
            echo json_encode([
                'status' => 'error',
                'message' => "Vui long cho {$wait} giay roi thu gui lai OTP."
            ]);
            exit;
        }
    }

    $resetCode = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expiresAt = date('Y-m-d H:i:s', strtotime('+' . OTP_TTL_MINUTES . ' minutes'));
    $requestIp = get_client_ip();

    $delStmt = $conn->prepare('DELETE FROM password_reset_tokens WHERE user_id = ? AND used = 0');
    $delStmt->execute([$user['id']]);

    $insertStmt = $conn->prepare('INSERT INTO password_reset_tokens (user_id, email, reset_code, expires_at, failed_attempts, requested_ip) VALUES (?, ?, ?, ?, 0, ?)');
    $insertStmt->execute([$user['id'], $email, $resetCode, $expiresAt, $requestIp]);

    $resetLink = $baseUrl . '/auth/forgot_password.html?step=2&code=' . urlencode($resetCode) . '&email=' . urlencode($email);

    // Professional OTP Email Template
    $subject = '[Đặt lại mật khẩu] Mã xác nhận OTP từ Hệ thống quản lý Bếp ăn CPC1';
    
    $htmlMessage = <<<HTML
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f5f5;
            color: #333;
        }
        .email-container {
            max-width: 600px;
            margin: 20px auto;
            background-color: #ffffff;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        .header {
            background: linear-gradient(135deg, #2c3e50 0%, #34495e 100%);
            color: #ffffff;
            padding: 30px 20px;
            text-align: center;
        }
        .header h1 {
            font-size: 24px;
            margin-bottom: 5px;
            font-weight: 600;
        }
        .header p {
            font-size: 14px;
            opacity: 0.9;
        }
        .content {
            padding: 30px 20px;
        }
        .greeting {
            font-size: 16px;
            margin-bottom: 20px;
            line-height: 1.6;
        }
        .alert-box {
            background-color: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
            font-size: 14px;
            color: #856404;
        }
        .otp-section {
            background-color: #f8f9fa;
            border: 2px dashed #2c3e50;
            border-radius: 8px;
            padding: 25px;
            margin: 25px 0;
            text-align: center;
        }
        .otp-label {
            font-size: 12px;
            text-transform: uppercase;
            color: #666;
            letter-spacing: 1px;
            margin-bottom: 10px;
        }
        .otp-code {
            font-size: 36px;
            font-weight: bold;
            color: #2c3e50;
            letter-spacing: 6px;
            font-family: 'Courier New', monospace;
            word-break: break-all;
        }
        .expiry-warning {
            font-size: 13px;
            color: #d32f2f;
            margin-top: 15px;
            font-weight: 500;
        }
        .instructions {
            background-color: #e3f2fd;
            border-left: 4px solid #2196f3;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
        }
        .instructions h3 {
            color: #1976d2;
            font-size: 14px;
            margin-bottom: 10px;
        }
        .instructions ol {
            margin-left: 20px;
            font-size: 13px;
            line-height: 1.8;
            color: #333;
        }
        .instructions li {
            margin-bottom: 8px;
        }
        .cta-button {
            display: inline-block;
            background-color: #2c3e50;
            color: #ffffff;
            padding: 12px 30px;
            border-radius: 4px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            margin: 20px 0;
            transition: background-color 0.3s;
        }
        .cta-button:hover {
            background-color: #1a252f;
        }
        .security-notice {
            background-color: #f3e5f5;
            border-left: 4px solid #9c27b0;
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
            font-size: 12px;
            color: #6a1b9a;
            line-height: 1.6;
        }
        .footer {
            background-color: #f8f9fa;
            padding: 20px;
            text-align: center;
            border-top: 1px solid #dee2e6;
            font-size: 12px;
            color: #666;
            line-height: 1.8;
        }
        .footer-link {
            color: #2c3e50;
            text-decoration: none;
        }
        .divider {
            height: 1px;
            background-color: #dee2e6;
            margin: 20px 0;
        }
        @media only screen and (max-width: 600px) {
            .email-container {
                margin: 10px;
            }
            .content {
                padding: 20px 15px;
            }
            .otp-code {
                font-size: 28px;
                letter-spacing: 4px;
            }
        }
    </style>
</head>
<body>
    <div class="email-container">
        <!-- Header -->
        <div class="header">
            <h1>🔒 Đặt lại mật khẩu</h1>
            <p>Hệ thống quản lý Bếp ăn CPC1</p>
        </div>

        <!-- Content -->
        <div class="content">
            <!-- Greeting -->
            <div class="greeting">
                Xin chào bạn,<br>
                <br>
                Bạn vừa yêu cầu đặt lại mật khẩu cho tài khoản <strong>{$email}</strong> trên Hệ thống quản lý Bếp ăn CPC1.
            </div>

            <!-- Alert -->
            <div class="alert-box">
                ⏰ <strong>Lưu ý quan trọng:</strong> Mã xác nhận này chỉ có hiệu lực trong <strong>{$OTP_TTL_MINUTES} phút</strong> kể từ lúc nhận email. Sau thời hạn này, bạn cần yêu cầu mã mới.
            </div>

            <!-- OTP Section -->
            <div class="otp-section">
                <div class="otp-label">Mã xác nhận OTP của bạn</div>
                <div class="otp-code">{$resetCode}</div>
                <div class="expiry-warning">
                    ⏳ Hết hạn lúc: {$expiresAt}
                </div>
            </div>

            <!-- Instructions -->
            <div class="instructions">
                <h3>📋 Các bước tiếp theo:</h3>
                <ol>
                    <li>Sao chép mã OTP bên trên (hoặc nhập thủ công)</li>
                    <li>Quay lại trang đặt lại mật khẩu</li>
                    <li>Dán mã OTP vào ô nhập liệu</li>
                    <li>Nhập mật khẩu mới (tối thiểu 8 ký tự)</li>
                    <li>Xác nhận và đăng nhập với mật khẩu mới</li>
                </ol>
            </div>

            <!-- CTA Button -->
            <div style="text-align: center;">
                <a href="{$resetLink}" class="cta-button">🔗 Đi tới trang đặt lại mật khẩu</a>
            </div>

            <!-- Security Notice -->
            <div class="security-notice">
                🛡️ <strong>Lưu ý bảo mật:</strong> 
                <ul style="margin: 10px 0 0 20px;">
                    <li>Không bao giờ chia sẻ mã OTP với bất kỳ ai</li>
                    <li>Nhân viên hỗ trợ sẽ không bao giờ yêu cầu mã OTP của bạn</li>
                    <li>Nếu bạn không yêu cầu, hãy bỏ qua email này</li>
                </ul>
            </div>

            <!-- Divider -->
            <div class="divider"></div>

            <!-- Support Info -->
            <div style="font-size: 13px; color: #666; line-height: 1.6;">
                <strong>Cần giúp đỡ?</strong><br>
                Nếu bạn gặp vấn đề hoặc không yêu cầu đặt lại mật khẩu, vui lòng liên hệ:
                <ul style="margin: 10px 0 0 20px;">
                    <li>📧 Email hỗ trợ: <a href="mailto:support@cpc1.local" class="footer-link">support@cpc1.local</a></li>
                    <li>📞 Hotline: 1900-1234 (giờ hành chính)</li>
                </ul>
            </div>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p>
                © 2024 Hệ thống quản lý Bếp ăn CPC1. Bảo lưu mọi quyền.<br>
                <a href="https://cpc1.local" class="footer-link">cpc1.local</a>
            </p>
            <p style="margin-top: 10px; font-style: italic; color: #999;">
                Đây là email tự động. Vui lòng không trả lời email này.
            </p>
        </div>
    </div>
</body>
</html>
HTML;

    $mailSent = send_reset_mail($email, $subject, $htmlMessage, $fromName, $fromEmail);

    error_log("Reset code for {$email}: {$resetCode} (expires: {$expiresAt})");

    if (!$mailSent) {
        // Do not expose OTP to client. Revoke token if email delivery failed.
        $revokeStmt = $conn->prepare('DELETE FROM password_reset_tokens WHERE user_id = ? AND used = 0');
        $revokeStmt->execute([$user['id']]);

        error_log("Failed to send reset OTP email to {$email}. Token revoked.");
        $message = 'He thong gui email dang tam thoi loi. Vui long thu lai sau.';
        if (is_local_environment()) {
            $message = 'Chua cau hinh SMTP hoac sai thong tin SMTP. Vui long cap nhat api/smtp_config.php va khoi dong lai Apache.';
        }
        echo json_encode([
            'status' => 'error',
            'message' => $message
        ]);
        exit;
    }

    ob_end_clean(); echo json_encode([
        'status' => 'success',
        'message' => 'Neu email ton tai, ma dat lai se duoc gui.'
    ]);
} catch (Exception $e) {
    ob_end_clean(); echo json_encode(['status' => 'error', 'message' => 'Loi he thong khi gui ma dat lai.']);
}
?>

