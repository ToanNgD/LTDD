<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Quy tắc mật khẩu (UC-1.3 bước 5, UC-1.5 bước 2): ≥ 8 ký tự, có chữ hoa, chữ thường, chữ số và ký tự đặc biệt. */
class StrongPassword implements ValidationRule
{
    public const MESSAGE = 'Mật khẩu mới phải có ít nhất 8 ký tự, gồm ít nhất 1 chữ hoa, 1 chữ thường, 1 chữ số và 1 ký tự đặc biệt.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;
        if (mb_strlen($value) < 8
            || preg_match('/[a-z]/', $value) !== 1
            || preg_match('/[A-Z]/', $value) !== 1
            || preg_match('/\d/', $value) !== 1
            || preg_match('/[^A-Za-z0-9]/', $value) !== 1) {
            $fail(self::MESSAGE);
        }
    }
}
