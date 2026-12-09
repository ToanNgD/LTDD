<?php

namespace App\Http\Requests\Checkin;

use Illuminate\Foundation\Http\FormRequest;

class StoreCheckinRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'string', 'max:100'],
            'meal_type' => ['required', 'in:lunch,dinner'],
            'force_walkin' => ['nullable', 'boolean'],
        ];
    }
}
