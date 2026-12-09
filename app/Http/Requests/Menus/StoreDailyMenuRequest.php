<?php

namespace App\Http\Requests\Menus;

use Illuminate\Foundation\Http\FormRequest;

class StoreDailyMenuRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'menu_date' => ['required', 'date_format:Y-m-d'],
            'breakfast' => ['nullable', 'string', 'max:5000'],
            'lunch' => ['nullable', 'string', 'max:5000'],
            'dinner' => ['nullable', 'string', 'max:5000'],
            'kitchen_notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
