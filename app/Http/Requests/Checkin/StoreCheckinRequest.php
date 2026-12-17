<?php

namespace App\Http\Requests\Checkin;

use Illuminate\Foundation\Http\FormRequest;

class StoreCheckinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('kitchen_staff') ?? false;
    }

    public function rules(): array
    {
        return [
            'method' => ['required', 'in:qr,manual'],
            'meal_id' => ['nullable', 'integer', 'exists:meal_registrations,id'],
            'employee_code' => ['nullable', 'string', 'max:150'],
            'qr_token' => ['required_if:method,qr', 'nullable', 'string', 'max:100'],
            'reason' => ['required_if:method,manual', 'nullable', 'string', 'max:1000'],
            // CI02: Bếp phải đối chiếu danh tính và xác nhận trước khi hệ thống ghi nhận nhận khay.
            'confirmed' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirmed.accepted' => 'Hãy đối chiếu danh tính và bấm Xác nhận phát suất trước khi ghi nhận.',
            'reason.required_if' => 'Bắt buộc nhập lý do check-in thủ công.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->input('method') === 'manual' && ! $this->filled('meal_id') && ! $this->filled('employee_code')) {
                $validator->errors()->add('employee_code', 'Chọn suất ăn cần check-in thủ công.');
            }
        });
    }
}
