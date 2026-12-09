<?php

namespace App\Http\Requests\Complaints;

use Illuminate\Foundation\Http\FormRequest;

class StoreComplaintRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meal_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.now()->subDays(2)->toDateString(),
                'before_or_equal:today',
            ],
            'complaint_type' => ['required', 'string', 'max:100'],
            'content' => ['required', 'string', 'max:5000'],
            'evidence_images' => ['nullable', 'array', 'max:5'],
            'evidence_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }
}
