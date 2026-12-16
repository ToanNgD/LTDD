<?php

namespace App\Http\Controllers;

use App\Http\Requests\Checkin\OverrideNoShowRequest;
use App\Http\Requests\Checkin\StoreCheckinRequest;
use App\Models\MealRegistration;
use App\Services\CheckinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CheckinController extends Controller
{
    public function store(StoreCheckinRequest $request, CheckinService $service): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $meal = $data['method'] === 'qr'
            ? $service->checkinByQr($data['qr_token'], $request->user())
            : $service->checkIn($request->user(), $data);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Đã xác nhận nhận suất ăn.',
                'meal' => [
                    'id' => $meal->id,
                    'employee_name' => $meal->user?->full_name,
                    'employee_code' => $meal->user?->employee_code,
                    'department' => $meal->user?->department?->name,
                    'serve_date' => $meal->serve_date->format('d/m/Y'),
                    'checked_at' => $meal->checkin?->checked_at?->format('H:i:s'),
                ],
            ]);
        }

        return back()->with('success', 'Đã check-in nhân viên '.($meal->user?->full_name ?? $meal->user?->email).'.');
    }

    public function undo(MealRegistration $attendance, Request $request, CheckinService $service): RedirectResponse
    {
        $service->undo($attendance, $request->user());

        return back()->with('success', 'Đã hoàn tác check-in.');
    }

    public function overrideNoShow(OverrideNoShowRequest $request, MealRegistration $attendance, CheckinService $service): RedirectResponse
    {
        $service->overrideNoShow($attendance->id, $request->user(), $request->validated('reason'));

        return back()->with('success', 'Đã xác nhận nhận suất muộn. Lịch sử No-show được lưu, không cấp thêm suất hoặc QR mới.');
    }
}
