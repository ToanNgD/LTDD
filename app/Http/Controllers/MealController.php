<?php

namespace App\Http\Controllers;

use App\Http\Requests\Meals\MealRegistrationRequest;
use App\Models\MealRegistration;
use App\Services\MealRegistrationService;
use Illuminate\Http\RedirectResponse;

class MealController extends Controller
{
    public function store(MealRegistrationRequest $request, MealRegistrationService $service): RedirectResponse
    {
        $service->register($request->user(), $request->validated('meal_date'));

        return back()->with('success', 'Đã cập nhật đăng ký suất ăn.');
    }

    public function cancel(MealRegistrationRequest $request, MealRegistrationService $service): RedirectResponse
    {
        $meal = MealRegistration::query()
            ->where('user_id', $request->user()->id)
            ->whereDate('serve_date', $request->validated('meal_date'))
            ->where('shift', $request->validated('meal_type'))
            ->where('status', MealRegistration::STATUS_REGISTERED)
            ->firstOrFail();

        $service->cancel($meal, $request->user());

        return back()->with('success', 'Đã hủy suất ăn.');
    }
}
