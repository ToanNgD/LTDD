<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * UC-1.1 / TKH01: đăng nhập bằng email doanh nghiệp và mật khẩu; tài khoản Chờ phân quyền hoặc Bị khóa không được
 * đăng nhập; mật khẩu ban đầu quá 24 giờ thì hướng dẫn dùng Quên mật khẩu (TKH14).
 */
class AuthenticationService
{
    public function __construct(protected AuditLogService $auditLog) {}

    public function authenticate(string $identity, string $password): User
    {
        $email = mb_strtolower(trim($identity));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        $storedPassword = (string) ($user?->password ?? '');
        $passwordMatches = $user && $storedPassword !== ''
            && (password_get_info($storedPassword)['algo'] !== null
                ? Hash::check($password, $storedPassword)
                : hash_equals($storedPassword, $password));

        if (! $passwordMatches) {
            if ($user) {
                $this->auditLog->log('user', $user->id, 'login_failed', $user->id, 'Đăng nhập thất bại: sai mật khẩu.');
            }
            throw ValidationException::withMessages([
                'identity' => 'Email doanh nghiệp hoặc mật khẩu không đúng.',
            ]);
        }

        if ($user->status !== User::STATUS_ACTIVE) {
            $this->auditLog->log('user', $user->id, 'login_blocked', $user->id, 'Từ chối đăng nhập do tài khoản '.($user->isLocked() ? 'bị khóa' : 'chờ phân quyền').'.');
            throw ValidationException::withMessages([
                'identity' => $user->isLocked()
                    ? 'Tài khoản đã bị khóa. Vui lòng liên hệ Admin. Đặt lại mật khẩu không mở khóa tài khoản.'
                    : 'Tài khoản đang chờ phân quyền. Vui lòng liên hệ Admin.',
            ]);
        }

        if ($user->initialPasswordExpired()) {
            $this->auditLog->log('user', $user->id, 'login_blocked', $user->id, 'Từ chối đăng nhập do mật khẩu ban đầu đã quá hạn.');
            throw ValidationException::withMessages([
                'identity' => 'Mật khẩu ban đầu đã hết hạn 24 giờ. Vui lòng chọn "Quên mật khẩu" để nhận mã OTP qua email cá nhân.',
            ]);
        }

        if (password_get_info($storedPassword)['algo'] === null) {
            $user->password = Hash::make($password);
            $user->save();
        }

        return $user;
    }
}
