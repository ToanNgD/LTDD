<?php

namespace App\Http\Requests\Menus;

use Illuminate\Foundation\Http\FormRequest;

class ApplyMenuTemplateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'start_date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
