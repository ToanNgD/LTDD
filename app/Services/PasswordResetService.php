<?php

namespace App\Services;

use App\Mail\PasswordResetCodeMail;
use App\Models\PasswordResetToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PasswordResetService
{
    public function requestCode(string $email, ?string $ip): void
    {
        $user = User::where('email', $email)->first();
        if (! $user) {
            return;
        }

        $active = PasswordResetToken::where('user_id', $user->id)
            ->where('used', false)
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();
        if ($active && $active->created_at?->greaterThan(now()->subSeconds(60))) {
            throw ValidationException::withMessages([
                'email' => 'Vui lòng đợi 60 giây trước khi yêu cầu mã mới.',
            ]);
        }

        $code = (string) random_int(100000, 999999);

        DB::transaction(function () use ($user, $email, $ip, $code) {
            PasswordResetToken::where('user_id', $user->id)->where('used', false)->update(['used' => true]);
            PasswordResetToken::create([
                'user_id' => $user->id,
                'email' => $email,
                'reset_code' => Hash::make($code),
                'expires_at' => now()->addMinutes(15),
                'used' => false,
                'failed_attempts' => 0,
                'requested_ip' => $ip,
                'created_at' => now(),
            ]);
            Mail::to($email)->send(new PasswordResetCodeMail($code));
        });
    }

    public function reset(string $email, string $code, string $password): void
    {
        $result = DB::transaction(function () use ($email, $code, $password) {
            $token = PasswordResetToken::where('email', $email)
                ->where('used', false)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $token) {
                return 'Mã xác minh không hợp lệ hoặc đã hết hạn.';
            }
            if ($token->expires_at->isPast()) {
                $token->used = true;
                $token->save();

                return 'Mã xác minh không hợp lệ hoặc đã hết hạn.';
            }
            if ($token->failed_attempts >= 5) {
                $token->used = true;
                $token->save();

                return 'Mã xác minh đã bị khóa. Vui lòng yêu cầu mã mới.';
            }

            $storedCode = (string) $token->reset_code;
            $isHashed = password_get_info($storedCode)['algo'] !== null;
            $matches = $isHashed ? Hash::check($code, $storedCode) : hash_equals($storedCode, $code);
            if (! $matches) {
                $token->failed_attempts++;
                if ($token->failed_attempts >= 5) {
                    $token->used = true;
                }
                $token->save();

                return 'Mã xác minh không chính xác.';
            }

            $user = User::whereKey($token->user_id)->lockForUpdate()->first();
            if (! $user) {
                $token->used = true;
                $token->save();

                return 'Tài khoản không còn tồn tại.';
            }

            $hashedPassword = Hash::make($password);
            if (Schema::hasColumn('users', 'password')) {
                $user->password = $hashedPassword;
            }
            if (Schema::hasColumn('users', 'password_hash')) {
                $user->password_hash = $hashedPassword;
            }
            $user->save();
            PasswordResetToken::where('user_id', $user->id)->where('used', false)->update(['used' => true]);

            return null;
        });

        if ($result !== null) {
            throw ValidationException::withMessages(['reset_code' => $result]);
        }
    }
}
