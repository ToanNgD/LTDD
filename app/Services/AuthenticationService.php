<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthenticationService
{
    public function authenticate(string $identity, string $password): User
    {
        $user = User::query()
            ->where('email', $identity)
            ->orWhere('username', $identity)
            ->first();

        $storedPassword = (string) ($user?->password ?: $user?->password_hash);
        $passwordMatches = $user && $storedPassword !== ''
            && (password_get_info($storedPassword)['algo'] !== null
                ? Hash::check($password, $storedPassword)
                : hash_equals($storedPassword, $password));

        if (! $passwordMatches) {
            throw ValidationException::withMessages([
                'identity' => 'Thông tin đăng nhập không chính xác.',
            ]);
        }

        if (! $user->is_approved || $user->is_blocked) {
            throw ValidationException::withMessages([
                'identity' => $user->is_blocked
                    ? 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.'
                    : 'Tài khoản đang chờ quản trị viên duyệt.',
            ]);
        }

        if (password_get_info($storedPassword)['algo'] === null) {
            $user->password = Hash::make($password);
            if ($user->getConnection()->getSchemaBuilder()->hasColumn('users', 'password_hash')) {
                $user->password_hash = $user->password;
            }
            $user->save();
        }

        return $user;
    }
}
