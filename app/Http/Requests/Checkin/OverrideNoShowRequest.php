<?php

namespace App\Http\Requests\Checkin;

use App\Models\MealCheckin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OverrideNoShowRequest extends FormRequest
{
    /** NS05: chỉ Bếp ghi đè No-show; Admin xem báo cáo và nhật ký, không trực tiếp ghi đè. */
    public function authorize(): bool
    {
        return $this->user()?->hasRole('kitchen_staff') ?? false;
    }

    public function rules(): array
    {
        return [
            'override_type' => ['required', Rule::in(array_keys(MealCheckin::OVERRIDE_TYPES))],
            'reason' => ['required', 'string', 'max:1000'],
            'confirmed_received' => ['required', 'accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'override_type.required' => 'Chọn loại ghi đè.',
            'confirmed_received.accepted' => 'Xác nhận đã đối chiếu đúng chủ suất và chưa có lần nhận hợp lệ.',
        ];
    }
}
