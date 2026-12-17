<?php

namespace App\Services;

use App\Mail\SecurityAlertMail;
use App\Models\OtpChallenge;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Quên mật khẩu và đặt lại mật khẩu (UC-1.4, UC-1.5, TKH11–TKH13).
 * Cần email doanh nghiệp + email cá nhân cùng thuộc một tài khoản đang hoạt động; OTP gửi tới email cá nhân.
 * Phản hồi chung, không tiết lộ tài khoản tồn tại. Xác minh OTP thành công cấp quyền đặt lại một lần trong 3 phút.
 */
class PasswordResetService
{
    public const PURPOSE = OtpChallenge::PURPOSE_PASSWORD_RESET;

    public const GENERIC_MESSAGE = 'Nếu thông tin phù hợp, hệ thống sẽ gửi mã đến email cá nhân đã đăng ký.';

    public function __construct(
        protected OtpService $otp,
        protected SettingsService $settings,
        protected AuditLogService $auditLog,
    ) {}

    public function findAccount(string $corporateEmail, string $personalEmail): ?User
    {
        return User::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($corporateEmail))])
            ->whereRaw('LOWER(personal_email) = ?', [mb_strtolower(trim($personalEmail))])
            ->where('status', User::STATUS_ACTIVE)
            ->first();
    }

    /**
     * Gửi (hoặc gửi lại) mã. Với yêu cầu đầu tiên luôn trả thông báo chung; khi gửi lại báo thời gian chờ nếu có.
     *
     * @return array{message: string, wait_seconds?: int}
     */
    public function requestCode(string $corporateEmail, string $personalEmail, bool $isResend = false, ?Carbon $now = null): array
    {
        $now ??= now();
        $user = $this->findAccount($corporateEmail, $personalEmail);
        if (! $user) {
            return ['message' => self::GENERIC_MESSAGE];
        }
        $result = $this->otp->send($user, self::PURPOSE, (string) $user->personal_email, 'khôi phục mật khẩu', $now);
        if ($isResend && $result['status'] === 'wait') {
            return ['message' => $this->otp->messageFor($result), 'wait_seconds' => $result['wait_seconds']];
        }
        if ($isResend && $result['status'] === 'locked') {
            return ['message' => $this->otp->messageFor($result)];
        }

        return ['message' => self::GENERIC_MESSAGE];
    }

    /**
     * Xác minh OTP; thành công thì cấp quyền đặt lại một lần trong 3 phút và trả mã quyền (lưu trong phiên).
     *
     * @return array{ok: bool, message: string, grant?: string, ended?: bool}
     */
    public function verify(string $corporateEmail, string $personalEmail, string $code, ?Carbon $now = null): array
    {
        $now ??= now();
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($corporateEmail))])
            ->whereRaw('LOWER(personal_email) = ?', [mb_strtolower(trim($personalEmail))])
            ->first();
        if (! $user) {
            return ['ok' => false, 'message' => 'Mã OTP không đúng hoặc đã hết hiệu lực.'];
        }
        if ($user->status !== User::STATUS_ACTIVE) {
            $this->otp->invalidateActive($user, self::PURPOSE, 'account_locked', $now);

            return ['ok' => false, 'ended' => true, 'message' => 'Tài khoản đang bị khóa hoặc chưa hoạt động. Vui lòng liên hệ Admin.'];
        }

        $result = $this->otp->verify($user, self::PURPOSE, $code, $now);
        if ($result['status'] !== 'ok') {
            return ['ok' => false, 'ended' => $result['status'] === 'locked', 'message' => $this->otp->messageFor($result)
                .($result['status'] === 'locked' ? ' Bạn vẫn có thể đăng nhập nếu nhớ mật khẩu.' : '')];
        }

        $grant = Str::random(40);
        $result['challenge']->update([
            'grant_expires_at' => $now->copy()->addMinutes($this->settings->int('reset_grant_minutes')),
            'code_hash' => Hash::make($grant),
        ]);
        $this->auditLog->log('user', $user->id, 'password_reset_verified', $user->id, 'Xác minh OTP khôi phục mật khẩu thành công.');

        return ['ok' => true, 'message' => 'Xác minh thành công. Hãy đặt mật khẩu mới trong '.$this->settings->int('reset_grant_minutes').' phút.', 'grant' => $result['challenge']->id.'|'.$grant];
    }

    public function grantIsValid(?string $grant, ?Carbon $now = null): ?OtpChallenge
    {
        $now ??= now();
        if (! $grant || ! str_contains($grant, '|')) {
            return null;
        }
        [$id, $secret] = explode('|', $grant, 2);
        $challenge = OtpChallenge::query()->with('user')->whereKey((int) $id)->where('purpose', self::PURPOSE)->first();
        if (! $challenge || $challenge->verified_at === null || $challenge->consumed_at !== null || $challenge->invalidated_at !== null
            || $challenge->grant_expires_at === null || $now->greaterThan($challenge->grant_expires_at)
            || ! Hash::check($secret, $challenge->code_hash)) {
            return null;
        }

        return $challenge;
    }

    public function reset(?string $grant, string $password, ?Carbon $now = null): void
    {
        $now ??= now();
        $message = DB::transaction(function () use ($grant, $password, $now): ?string {
            $challenge = $this->grantIsValid($grant, $now);
            if (! $challenge) {
                return 'Quyền đặt lại mật khẩu không còn hiệu lực. Vui lòng thực hiện lại Quên mật khẩu.';
            }
            $user = User::query()->whereKey($challenge->user_id)->lockForUpdate()->firstOrFail();
            if ($user->status !== User::STATUS_ACTIVE) {
                $challenge->update(['invalidated_at' => $now, 'invalidation_reason' => 'account_locked']);

                return 'Tài khoản đang bị khóa. Vui lòng liên hệ Admin.';
            }
            if (Hash::check($password, (string) $user->password)) {
                throw ValidationException::withMessages(['password' => 'Mật khẩu mới không được trùng mật khẩu hiện tại.']);
            }

            $user->forceFill([
                'password' => Hash::make($password),
                'must_change_password' => false,
                'initial_password_expires_at' => null,
                'remember_token' => Str::random(60),
            ])->save();
            $challenge->update(['consumed_at' => $now]);
            OtpChallenge::query()->where('user_id', $user->id)->whereKeyNot($challenge->id)->whereNull('consumed_at')->whereNull('invalidated_at')
                ->update(['invalidated_at' => $now, 'invalidation_reason' => 'password_reset']);
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $this->auditLog->log('user', $user->id, 'reset_password', $user->id, 'Đặt lại mật khẩu bằng OTP; thu hồi các phiên đăng nhập cũ.');
            $this->sendAlert($user, 'đặt lại mật khẩu', $now);

            return null;
        });

        if ($message !== null) {
            throw ValidationException::withMessages(['grant' => $message]);
        }
    }

    public function cancel(?string $corporateEmail, ?string $personalEmail, ?string $grant): void
    {
        if ($challenge = $this->grantIsValid($grant)) {
            $challenge->update(['invalidated_at' => now(), 'invalidation_reason' => 'cancelled']);
        }
        if ($corporateEmail && $personalEmail && ($user = $this->findAccount($corporateEmail, $personalEmail))) {
            $this->otp->invalidateActive($user, self::PURPOSE, 'cancelled');
        }
    }

    public function sendAlert(User $user, string $event, Carbon $at): void
    {
        $to = $user->personal_email ?: $user->email;
        if (! $to) {
            return;
        }
        try {
            Mail::to($to)->send(new SecurityAlertMail((string) ($user->full_name ?: $user->email), $event, $at->format('H:i d/m/Y')));
        } catch (\Throwable $exception) {
            // Lỗi gửi cảnh báo không đảo ngược thao tác đã hoàn tất.
            Log::warning('Gửi email cảnh báo bảo mật thất bại', ['user_id' => $user->id, 'error' => $exception->getMessage()]);
        }
    }
}
