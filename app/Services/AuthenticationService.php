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
            ->where(function ($query) use ($identity): void {
                $query->where('email', $identity)->orWhere('employee_code', $identity);
            })
            ->first();

        $storedPassword = (string) ($user?->password ?? '');
        $passwordMatches = $user && $storedPassword !== ''
            && (password_get_info($storedPassword)['algo'] !== null
                ? Hash::check($password, $storedPassword)
                : hash_equals($storedPassword, $password));

        if (! $passwordMatches) {
            throw ValidationException::withMessages([
                'identity' => 'Thông tin đăng nhập không chính xác.',
            ]);
        }

        if ($user->status !== User::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'identity' => $user->isLocked()
                    ? 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.'
                    : 'Tài khoản đang chờ quản trị viên duyệt.',
            ]);
        }

        if (password_get_info($storedPassword)['algo'] === null) {
            $user->password = Hash::make($password);
            $user->save();
        }

        return $user;
    }
}
