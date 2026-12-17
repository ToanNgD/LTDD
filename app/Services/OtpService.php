<?php

namespace App\Services;

use App\Mail\OtpCodeMail;
use App\Models\OtpChallenge;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * OTP theo TKH13: 6 chữ số, hiệu lực 2 phút từ lúc gửi thành công, dùng một lần; tối đa 5 lần gửi/15 phút cho mỗi
 * tài khoản và mục đích, cách nhau ≥ 60 giây; sai 3 lần liên tiếp thì vô hiệu mã và tạm khóa xác minh 15 phút.
 * Gửi lại không đặt lại số lần sai; mã hết hạn hoặc bị thay thế không tính là một lần nhập sai.
 */
class OtpService
{
    public function __construct(
        protected SettingsService $settings,
        protected AuditLogService $auditLog,
    ) {}

    public function lockedUntil(User $user, string $purpose, ?Carbon $now = null): ?Carbon
    {
        $now ??= now();

        $value = OtpChallenge::query()->where('user_id', $user->id)->where('purpose', $purpose)
            ->where('locked_until', '>', $now)->max('locked_until');

        return $value ? Carbon::parse($value) : null;
    }

    /** Thời gian còn phải chờ trước khi được gửi mã mới (giây); 0 nếu được gửi. */
    public function waitSeconds(User $user, string $purpose, ?Carbon $now = null): int
    {
        $now ??= now();
        $sent = OtpChallenge::query()->where('user_id', $user->id)->where('purpose', $purpose)->whereNotNull('sent_at')
            ->where('sent_at', '>', $now->copy()->subMinutes($this->settings->int('otp_send_window_minutes')))
            ->orderBy('sent_at')->pluck('sent_at')->map(fn ($value) => Carbon::parse($value));
        $wait = 0;
        if ($sent->count() >= $this->settings->int('otp_max_sends')) {
            $wait = max($wait, (int) ceil($now->diffInSeconds($sent->first()->copy()->addMinutes($this->settings->int('otp_send_window_minutes')), false)));
        }
        if ($sent->isNotEmpty()) {
            $wait = max($wait, (int) ceil($now->diffInSeconds($sent->last()->copy()->addSeconds($this->settings->int('otp_send_cooldown_seconds')), false)));
        }

        return max(0, $wait);
    }

    /**
     * @return array{status: 'sent'|'locked'|'wait'|'send_failed', wait_seconds?: int, until?: Carbon}
     */
    public function send(User $user, string $purpose, string $email, string $purposeLabel, ?Carbon $now = null): array
    {
        $now ??= now();
        if ($until = $this->lockedUntil($user, $purpose, $now)) {
            return ['status' => 'locked', 'until' => $until];
        }
        if (($wait = $this->waitSeconds($user, $purpose, $now)) > 0) {
            return ['status' => 'wait', 'wait_seconds' => $wait];
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttl = $this->settings->int('otp_ttl_minutes');
        $previous = $this->activeChallenge($user, $purpose);
        $challenge = OtpChallenge::query()->create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'failed_attempts' => $previous?->failed_attempts ?? 0,
            'expires_at' => $now->copy()->addMinutes($ttl),
            'created_at' => $now,
        ]);

        try {
            Mail::to($email)->send(new OtpCodeMail($code, $purposeLabel, $ttl));
        } catch (\Throwable $exception) {
            Log::warning('Gửi OTP thất bại', ['user_id' => $user->id, 'purpose' => $purpose, 'error' => $exception->getMessage()]);
            $challenge->update(['invalidated_at' => $now, 'invalidation_reason' => 'send_failed']);

            return ['status' => 'send_failed'];
        }

        $sentAt = now();
        DB::transaction(function () use ($challenge, $previous, $sentAt, $ttl): void {
            if ($previous) {
                $previous->update(['invalidated_at' => $sentAt, 'invalidation_reason' => 'replaced']);
            }
            $challenge->update(['sent_at' => $sentAt, 'expires_at' => $sentAt->copy()->addMinutes($ttl)]);
        });
        $this->auditLog->log('user', $user->id, 'otp_sent', $user->id, 'Gửi mã OTP '.$purposeLabel.'.');

        return ['status' => 'sent'];
    }

    /**
     * @return array{status: 'ok'|'locked'|'expired'|'replaced'|'wrong'|'none', remaining?: int, until?: Carbon, challenge?: OtpChallenge}
     */
    public function verify(User $user, string $purpose, string $code, ?Carbon $now = null): array
    {
        $now ??= now();
        if ($until = $this->lockedUntil($user, $purpose, $now)) {
            return ['status' => 'locked', 'until' => $until];
        }

        return DB::transaction(function () use ($user, $purpose, $code, $now): array {
            $challenge = OtpChallenge::query()->where('user_id', $user->id)->where('purpose', $purpose)
                ->whereNotNull('sent_at')->whereNull('verified_at')->whereNull('consumed_at')->whereNull('invalidated_at')
                ->latest('sent_at')->latest('id')->lockForUpdate()->first();
            if (! $challenge) {
                return ['status' => $this->matchesReplaced($user, $purpose, $code, $now) ? 'replaced' : 'none'];
            }
            if ($now->greaterThan($challenge->expires_at)) {
                return ['status' => 'expired'];
            }
            if (Hash::check($code, $challenge->code_hash)) {
                $challenge->update(['verified_at' => $now]);

                return ['status' => 'ok', 'challenge' => $challenge->refresh()];
            }
            if ($this->matchesReplaced($user, $purpose, $code, $now)) {
                return ['status' => 'replaced'];
            }

            $failed = $challenge->failed_attempts + 1;
            $max = $this->settings->int('otp_max_attempts');
            if ($failed >= $max) {
                $until = $now->copy()->addMinutes($this->settings->int('otp_lock_minutes'));
                $challenge->update(['failed_attempts' => $failed, 'invalidated_at' => $now, 'invalidation_reason' => 'too_many_attempts', 'locked_until' => $until]);
                $this->auditLog->log('user', $user->id, 'otp_locked', $user->id, 'Nhập sai OTP '.$failed.' lần liên tiếp; tạm khóa xác minh đến '.$until->format('H:i d/m/Y').'.');

                return ['status' => 'locked', 'until' => $until];
            }
            $challenge->update(['failed_attempts' => $failed]);
            $this->auditLog->log('user', $user->id, 'otp_failed', $user->id, 'Nhập sai OTP lần '.$failed.'.');

            return ['status' => 'wrong', 'remaining' => $max - $failed];
        });
    }

    public function invalidateActive(User $user, string $purpose, string $reason, ?Carbon $now = null): void
    {
        OtpChallenge::query()->where('user_id', $user->id)->where('purpose', $purpose)
            ->whereNull('consumed_at')->whereNull('invalidated_at')
            ->update(['invalidated_at' => $now ?? now(), 'invalidation_reason' => $reason]);
    }

    public function messageFor(array $result): string
    {
        return match ($result['status']) {
            'locked' => 'Xác minh OTP đang tạm khóa đến '.$result['until']->format('H:i d/m/Y').'. Vui lòng thử lại sau.',
            'expired' => 'Mã OTP đã hết hạn. Hãy chọn "Gửi lại mã OTP" để nhận mã mới (không tính là một lần nhập sai).',
            'replaced' => 'Mã này đã bị thay thế. Hãy nhập mã được gửi gần nhất (không tính là một lần nhập sai).',
            'wrong' => 'Mã OTP không đúng. Bạn còn '.$result['remaining'].' lần thử.',
            'none' => 'Chưa có mã OTP còn hiệu lực. Hãy yêu cầu gửi mã.',
            'wait' => 'Vui lòng chờ '.$result['wait_seconds'].' giây trước khi gửi lại mã OTP.',
            'send_failed' => 'Chưa gửi được mã OTP. Vui lòng thử lại.',
            default => '',
        };
    }

    protected function activeChallenge(User $user, string $purpose): ?OtpChallenge
    {
        return OtpChallenge::query()->where('user_id', $user->id)->where('purpose', $purpose)
            ->whereNotNull('sent_at')->whereNull('verified_at')->whereNull('consumed_at')->whereNull('invalidated_at')
            ->latest('sent_at')->latest('id')->first();
    }

    protected function matchesReplaced(User $user, string $purpose, string $code, Carbon $now): bool
    {
        return OtpChallenge::query()->where('user_id', $user->id)->where('purpose', $purpose)
            ->where('invalidation_reason', 'replaced')
            ->where('created_at', '>', $now->copy()->subMinutes($this->settings->int('otp_send_window_minutes')))
            ->latest('id')->limit(5)->get()
            ->contains(fn (OtpChallenge $old) => Hash::check($code, $old->code_hash));
    }
}
