<?php

namespace App\Http\Controllers;

use App\Http\Requests\Meals\MealRegistrationRequest;
use App\Models\MealRegistration;
use App\Services\MealRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MealController extends Controller
{
    public function store(MealRegistrationRequest $request, MealRegistrationService $service): RedirectResponse
    {
        $meal = $service->register($request->user(), $request->validated('meal_date'));

        return back()->with('success', 'Đã đăng ký suất ăn ngày '.$meal->serve_date->format('d/m/Y').'. Mã QR đã được cấp.');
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

    /** DK05: đổi ngày = hủy suất cũ rồi đăng ký suất mới; báo rõ kết quả từng thao tác. */
    public function changeDate(Request $request, MealRegistration $meal, MealRegistrationService $service): RedirectResponse
    {
        abort_unless($meal->user_id === $request->user()->id, 403);
        $data = $request->validate(['new_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']], [
            'new_date.required' => 'Chọn ngày ăn mới.',
            'new_date.after_or_equal' => 'Ngày ăn mới không được ở quá khứ.',
        ]);
        $result = $service->changeDate($meal, $request->user(), $data['new_date']);

        return back()->with($result['registered'] ? 'success' : 'warning', $result['cancel_message'].' '.$result['register_message']);
    }

    /** CI01, UC-4.3 A2: cấp lại mã QR khi mất hoặc lộ mã. */
    public function reissueQr(Request $request, MealRegistration $meal, MealRegistrationService $service): RedirectResponse
    {
        abort_unless($meal->user_id === $request->user()->id, 403);
        $service->regenerateQR($meal, $request->user());

        return back()->with('success', 'Đã cấp lại mã QR cho suất ngày '.$meal->serve_date->format('d/m/Y').'. Mã cũ không còn hiệu lực.');
    }
}
