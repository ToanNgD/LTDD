<?php

namespace App\Http\Requests\Menus;

use Illuminate\Foundation\Http\FormRequest;

class RejectMenuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rejection_reason' => ['required', 'string', 'max:2000'],
            'version' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function messages(): array
    {
        return ['rejection_reason.required' => 'Vui lòng nhập lý do từ chối.'];
    }
}
