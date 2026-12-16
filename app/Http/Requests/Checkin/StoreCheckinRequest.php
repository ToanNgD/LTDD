<?php

namespace App\Http\Requests\Checkin;

use Illuminate\Foundation\Http\FormRequest;

class StoreCheckinRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'method' => ['required', 'in:qr,manual'],
            'employee_code' => ['required_if:method,manual', 'nullable', 'string', 'max:30'],
            'qr_token' => ['required_if:method,qr', 'nullable', 'string', 'max:100'],
            'reason' => ['required_if:method,manual', 'nullable', 'string', 'max:1000'],
        ];
    }
}
