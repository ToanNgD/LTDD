<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ForgotPasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'corporate_email' => ['required', 'email', 'max:150'],
            'personal_email' => ['required', 'email', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'corporate_email.required' => 'Vui lòng nhập email doanh nghiệp.',
            'corporate_email.email' => 'Email doanh nghiệp không đúng định dạng.',
            'personal_email.required' => 'Vui lòng nhập email cá nhân.',
            'personal_email.email' => 'Email cá nhân không đúng định dạng.',
        ];
    }
}
