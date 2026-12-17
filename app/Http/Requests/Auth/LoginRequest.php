<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // TKH01: đăng nhập bằng email doanh nghiệp và mật khẩu.
            'identity' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'min:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'identity.required' => 'Vui lòng nhập email doanh nghiệp.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
        ];
    }
}
