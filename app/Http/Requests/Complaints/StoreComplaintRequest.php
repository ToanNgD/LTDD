<?php

namespace App\Http\Requests\Complaints;

use Illuminate\Foundation\Http\FormRequest;

class StoreComplaintRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meal_registration_id' => ['required', 'integer', 'exists:meal_registrations,id'],
            // PH01: nội dung bắt buộc, phân loại và ảnh là tùy chọn.
            'category' => ['nullable', 'string', 'max:100'],
            'content' => ['required', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    public function messages(): array
    {
        return [
            'content.required' => 'Vui lòng nhập nội dung phản hồi.',
            'image.max' => 'Ảnh tối đa 4 MB.',
            'image.mimes' => 'Ảnh phải là JPG, PNG hoặc WEBP.',
        ];
    }
}
