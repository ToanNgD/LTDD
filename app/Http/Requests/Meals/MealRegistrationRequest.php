<?php

namespace App\Http\Requests\Meals;

use App\Services\SettingsService;
use Illuminate\Foundation\Http\FormRequest;

class MealRegistrationRequest extends FormRequest
{
    public function rules(): array
    {
        $openDays = app(SettingsService::class)->int('registration_open_days');

        return [
            'meal_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.now()->toDateString(),
                'before_or_equal:'.now()->addDays($openDays)->toDateString(),
            ],
            'meal_type' => ['required', 'in:lunch'],
        ];
    }

    public function messages(): array
    {
        return [
            'meal_date.after_or_equal' => 'Không thể đăng ký hoặc hủy suất của ngày đã qua.',
            'meal_date.before_or_equal' => 'Chỉ được đăng ký trong '.app(SettingsService::class)->int('registration_open_days').' ngày tới.',
        ];
    }
}
