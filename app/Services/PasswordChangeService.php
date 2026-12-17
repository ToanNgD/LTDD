<?php

namespace App\Services;

use App\Models\OtpChallenge;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Đổi mật khẩu (UC-1.3, TKH10, TKH14): kiểm tra mật khẩu hiện tại (sai 3 lần → tạm khóa 15 phút và đăng xuất),
 * kiểm tra mật khẩu mới, gửi OTP tới email cá nhân, chỉ lưu khi OTP, tài khoản và phiên hợp lệ.
 */
class PasswordChangeService
{
    public const PURPOSE = OtpChallenge::PURPOSE_CHANGE_PASSWORD;

    public function __construct(
        protected OtpService $otp,
        protected SettingsService $settings,
        protected AuditLogService $auditLog,
        protected PasswordResetService $reset,
    ) {}

    public function lockedUntil(User $user, ?Carbon $now = null): ?Carbon
    {
        $now ??= now();
        $passwordLock = $user->password_change_locked_until && $user->password_change_locked_until->greaterThan($now) ? $user->password_change_locked_until : null;
        $otpLock = $this->otp->lockedUntil($user, self::PURPOSE, $now);

        return collect([$passwordLock, $otpLock])->filter()->sortDesc()->first();
    }

    /**
     * @return array{status: 'ok'|'wrong'|'locked', remaining?: int, until?: Carbon, just_locked?: bool}
     */
    public function verifyCurrent(User $user, string $currentPassword, ?Carbon $now = null): array
    {
        $now ??= now();
        if ($until = $this->lockedUntil($user, $now)) {
            return ['status' => 'locked', 'until' => $until];
        }

        return DB::transaction(function () use ($user, $currentPassword, $now): array {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (Hash::check($currentPassword, (string) $locked->password)) {
                $locked->forceFill(['password_change_failed_attempts' => 0])->save();

                return ['status' => 'ok'];
            }
            $failed = $locked->password_change_failed_attempts + 1;
            $max = $this->settings->int('password_change_max_attempts');
            if ($failed >= $max) {
                $until = $now->copy()->addMinutes($this->settings->int('otp_lock_minutes'));
                $locked->forceFill(['password_change_failed_attempts' => 0, 'password_change_locked_until' => $until])->save();
                $this->otp->invalidateActive($locked, self::PURPOSE, 'password_change_locked', $now);
                $this->auditLog->log('user', $locked->id, 'change_password_locked', $locked->id, 'Sai mật khẩu hiện tại '.$failed.' lần liên tiếp; tạm khóa đổi mật khẩu đến '.$until->format('H:i d/m/Y').' và đăng xuất.');

                return ['status' => 'locked', 'until' => $until, 'just_locked' => true];
            }
            $locked->forceFill(['password_change_failed_attempts' => $failed])->save();
            $this->auditLog->log('user', $locked->id, 'change_password_failed', $locked->id, 'Nhập sai mật khẩu hiện tại lần '.$failed.'.');

            return ['status' => 'wrong', 'remaining' => $max - $failed];
        });
    }

    /** @return array{status: string, wait_seconds?: int, until?: Carbon} */
    public function sendOtp(User $user, ?Carbon $now = null): array
    {
        $now ??= now();
        if (! $user->personal_email) {
            throw ValidationException::withMessages(['password' => 'Tài khoản chưa có email cá nhân để nhận OTP. Vui lòng liên hệ Admin cập nhật.']);
        }
        if ($until = $this->lockedUntil($user, $now)) {
            return ['status' => 'locked', 'until' => $until];
        }

        return $this->otp->send($user, self::PURPOSE, $user->personal_email, 'đổi mật khẩu', $now);
    }

    /**
     * Xác minh OTP và lưu mật khẩu mới (băm đã chuẩn bị trước).
     *
     * @return array{status: 'saved'|'initial_saved'|'otp_error'|'invalid', message: string}
     */
    public function confirm(User $user, string $code, string $newPasswordHash, ?string $currentSessionId, ?Carbon $now = null): array
    {
        $now ??= now();
        $fresh = $user->fresh();
        if (! $fresh || $fresh->status !== User::STATUS_ACTIVE) {
            $this->otp->invalidateActive($user, self::PURPOSE, 'account_inactive', $now);

            return ['status' => 'invalid', 'message' => 'Tài khoản không còn hoạt động. Vui lòng liên hệ Admin.'];
        }
        if ($fresh->initialPasswordExpired()) {
            $this->otp->invalidateActive($user, self::PURPOSE, 'initial_password_expired', $now);

            return ['status' => 'invalid', 'message' => 'Mật khẩu ban đầu đã hết hạn 24 giờ. Vui lòng dùng chức năng Quên mật khẩu.'];
        }

        $result = $this->otp->verify($fresh, self::PURPOSE, $code, $now);
        if ($result['status'] !== 'ok') {
            return ['status' => $result['status'] === 'locked' ? 'invalid' : 'otp_error', 'message' => $this->otp->messageFor($result)];
        }

        $wasInitial = $fresh->usesInitialPassword();
        DB::transaction(function () use ($fresh, $newPasswordHash, $result, $now, $currentSessionId): void {
            $fresh->forceFill([
                'password' => $newPasswordHash,
                'must_change_password' => false,
                'initial_password_expires_at' => null,
                'password_change_failed_attempts' => 0,
            ])->save();
            $result['challenge']->update(['consumed_at' => $now]);
            // Thu hồi các phiên khác của tài khoản (TKH10).
            DB::table('sessions')->where('user_id', $fresh->id)->when($currentSessionId, fn ($q) => $q->where('id', '!=', $currentSessionId))->delete();
            $this->auditLog->log('user', $fresh->id, 'change_password', $fresh->id, 'Đổi mật khẩu thành công; thu hồi các phiên khác.');
        });
        $this->reset->sendAlert($fresh, 'đổi mật khẩu', $now);

        return $wasInitial
            ? ['status' => 'initial_saved', 'message' => 'Đổi mật khẩu ban đầu thành công. Vui lòng đăng nhập lại bằng mật khẩu mới.']
            : ['status' => 'saved', 'message' => 'Đổi mật khẩu thành công.'];
    }

    public function cancel(User $user): void
    {
        $this->otp->invalidateActive($user, self::PURPOSE, 'cancelled');
    }
}
