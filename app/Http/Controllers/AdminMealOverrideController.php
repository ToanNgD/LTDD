<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\OverrideMealRegistrationRequest;
use App\Services\AdminMealOverrideService;
use Illuminate\Http\RedirectResponse;

class AdminMealOverrideController extends Controller
{
    public function store(OverrideMealRegistrationRequest $request, AdminMealOverrideService $service): RedirectResponse
    {
        $name = $service->apply($request->user(), $request->validated());

        return back()->with('success', "Đã cập nhật suất ăn của {$name}.");
    }
}
