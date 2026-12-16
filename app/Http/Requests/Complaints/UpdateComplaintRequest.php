<?php

namespace App\Http\Requests\Complaints;

use Illuminate\Foundation\Http\FormRequest;

class UpdateComplaintRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'action' => ['required', 'in:reply,escalate'],
            'reply_content' => ['required_if:action,reply', 'nullable', 'string', 'max:3000'],
            'escalate_reason' => ['required_if:action,escalate', 'nullable', 'string', 'max:3000'],
        ];
    }
}
