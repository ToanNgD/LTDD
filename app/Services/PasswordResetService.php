<?php

namespace App\Services;

use App\Mail\PasswordResetCodeMail;
use App\Models\PasswordResetCode;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class PasswordResetService
{
    public function requestCode(string $email, ?string $requestedIp = null): void
    {
        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            return;
        }

        $now = now();
        $sendWindowMinutes = max(1, (int) SystemSetting::getValue('otp_send_window_minutes', '15'));
        $sendLimit = max(1, (int) SystemSetting::getValue('otp_max_sends', '5'));
        $cooldownSeconds = max(0, (int) SystemSetting::getValue('otp_send_cooldown_seconds', '60'));
        $code = (string) random_int(100000, 999999);
        $canSend = DB::transaction(function () use ($user, $email, $requestedIp, $code, $now, $sendWindowMinutes, $sendLimit, $cooldownSeconds): bool {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $recentCodes = PasswordResetCode::query()
                ->where('user_id', $user->id)
                ->where('created_at', '>=', $now->copy()->subMinutes($sendWindowMinutes))
                ->latest('created_at');

            if ($recentCodes->count() >= $sendLimit) {
                return false;
            }

            $latestCode = (clone $recentCodes)->first();
            if ($latestCode && $latestCode->created_at?->greaterThan($now->copy()->subSeconds($cooldownSeconds))) {
                return false;
            }

            PasswordResetCode::query()
                ->where('user_id', $user->id)
                ->where('used', false)
                ->update(['used' => true]);

            PasswordResetCode::create([
                'user_id' => $user->id,
                'email' => $email,
                'reset_code' => Hash::make($code),
                'failed_attempts' => 0,
                'expires_at' => $now->copy()->addMinutes(30),
                'used' => false,
                'requested_ip' => $requestedIp,
                'created_at' => $now,
            ]);

            return true;
        });

        if ($canSend) {
            Mail::to($email)->send(new PasswordResetCodeMail($code));
        }
    }

    public function reset(string $email, string $code, string $password): void
    {
        $result = DB::transaction(function () use ($email, $code, $password): ?string {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            $resetCode = $user
                ? PasswordResetCode::query()
                    ->where('user_id', $user->id)
                    ->where('email', $email)
                    ->where('used', false)
                    ->latest('created_at')
                    ->lockForUpdate()
                    ->first()
                : null;

            if (! $resetCode) {
                return 'Mã xác minh không hợp lệ hoặc đã hết hạn.';
            }
            if ($resetCode->expires_at->isPast()) {
                $resetCode->update(['used' => true]);

                return 'Mã xác minh không hợp lệ hoặc đã hết hạn.';
            }

            $attemptLimit = max(1, (int) SystemSetting::getValue('otp_max_attempts', '5'));
            if ($resetCode->failed_attempts >= $attemptLimit) {
                $resetCode->update(['used' => true]);

                return 'Mã xác minh đã bị khóa. Vui lòng yêu cầu mã mới.';
            }

            if (! Hash::check($code, $resetCode->reset_code)) {
                $failedAttempts = $resetCode->failed_attempts + 1;
                $resetCode->update([
                    'failed_attempts' => $failedAttempts,
                    'used' => $failedAttempts >= $attemptLimit,
                ]);

                return $failedAttempts >= $attemptLimit
                    ? 'Mã xác minh đã bị khóa. Vui lòng yêu cầu mã mới.'
                    : 'Mã xác minh không chính xác.';
            }

            $hashedPassword = Hash::make($password);
            $user->forceFill(['password' => $hashedPassword])->save();

            DB::table('sessions')->where('user_id', $user->id)->delete();
            $resetCode->update(['used' => true]);
            PasswordResetCode::query()
                ->where('user_id', $user->id)
                ->where('id', '<>', $resetCode->id)
                ->where('used', false)
                ->update(['used' => true]);

            return null;
        });

        if ($result !== null) {
            throw ValidationException::withMessages(['reset_code' => $result]);
        }
    }
}
