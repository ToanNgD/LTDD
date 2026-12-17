<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'full_name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'regex:/^0\d{9,10}$/'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif', 'max:4096'],
        ];
    }

    public function messages(): array
    {
        return [
            'full_name.required' => 'Họ tên không được bỏ trống.',
            'phone.regex' => 'Số điện thoại phải bắt đầu bằng 0 và có 10–11 chữ số.',
        ];
    }
}
