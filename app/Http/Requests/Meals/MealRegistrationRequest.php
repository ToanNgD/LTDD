<?php

namespace App\Http\Requests\Meals;

use Illuminate\Foundation\Http\FormRequest;

class MealRegistrationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meal_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:today',
                'before_or_equal:'.today()->addDays(config('qlba.meal_registration_days', 7))->toDateString(),
            ],
            'meal_type' => ['required', 'in:lunch'],
        ];
    }
}
