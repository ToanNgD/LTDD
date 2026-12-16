<?php

namespace App\Http\Requests\Menus;

use Illuminate\Foundation\Http\FormRequest;

class StoreMenuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'menu_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'unique:menus,serve_date'],
            'dishes' => ['nullable', 'string', 'max:5000'],
            'kitchen_notes' => ['nullable', 'string', 'max:5000'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ];
    }
}
