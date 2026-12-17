<?php

namespace App\Rules;

use App\Services\SettingsService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Email cá nhân (nhận thông tin tài khoản và OTP) phải khác email doanh nghiệp: không dùng đuôi email doanh nghiệp. */
class PersonalEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }
        $domain = mb_strtolower(trim(app(SettingsService::class)->get('corporate_email_domain')));
        if ($domain !== '' && str_ends_with(mb_strtolower(trim($value)), '@'.$domain)) {
            $fail('Email cá nhân phải khác email doanh nghiệp. Vui lòng dùng email không có đuôi @'.$domain.'.');
        }
    }
}
