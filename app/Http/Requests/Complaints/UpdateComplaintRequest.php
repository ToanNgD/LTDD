<?php

namespace App\Http\Requests\Complaints;

use Illuminate\Foundation\Http\FormRequest;

class UpdateComplaintRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:in_progress,resolved,rejected'],
            'admin_note' => ['nullable', 'string', 'max:3000'],
            'response_note' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
