<?php

namespace App\Http\Requests\Notices;

use Illuminate\Foundation\Http\FormRequest;

class UpdateNoticeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:10000'],
            'target_role' => ['required', 'in:all,employee,kitchen_staff'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
