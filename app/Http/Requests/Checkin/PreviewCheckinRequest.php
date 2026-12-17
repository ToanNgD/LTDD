<?php

namespace App\Http\Requests\Checkin;

use Illuminate\Foundation\Http\FormRequest;

class PreviewCheckinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('kitchen_staff') ?? false;
    }

    public function rules(): array
    {
        return [
            'method' => ['required', 'in:qr,manual'],
            'qr_token' => ['required_if:method,qr', 'nullable', 'string', 'max:100'],
            'employee_code' => ['required_if:method,manual', 'nullable', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_code.required_if' => 'Nhập mã nhân viên hoặc họ tên để tìm suất.',
            'qr_token.required_if' => 'Chưa có mã QR để kiểm tra.',
        ];
    }
}
