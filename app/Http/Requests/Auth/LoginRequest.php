<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'identity' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'min:6'],
        ];
    }
}
