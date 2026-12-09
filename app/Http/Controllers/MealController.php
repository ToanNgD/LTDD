<?php

namespace App\Http\Controllers;

use App\Http\Requests\Meals\MealRegistrationRequest;
use App\Services\MealRegistrationService;
use Illuminate\Http\RedirectResponse;

class MealController extends Controller
{
    public function store(MealRegistrationRequest $request, MealRegistrationService $service): RedirectResponse
    {
        $service->register($request->user(), $request->validated());

        return back()->with('success', 'Đã cập nhật đăng ký suất ăn.');
    }

    public function cancel(MealRegistrationRequest $request, MealRegistrationService $service): RedirectResponse
    {
        $service->cancel($request->user(), $request->validated());

        return back()->with('success', 'Đã hủy suất ăn.');
    }
}
