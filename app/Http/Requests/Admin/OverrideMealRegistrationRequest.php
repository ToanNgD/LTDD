<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class OverrideMealRegistrationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'string', 'max:50'],
            'action' => ['required', 'in:on,off'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
