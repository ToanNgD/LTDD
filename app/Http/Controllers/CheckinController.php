<?php

namespace App\Http\Controllers;

use App\Http\Requests\Checkin\OverrideNoShowRequest;
use App\Http\Requests\Checkin\PreviewCheckinRequest;
use App\Http\Requests\Checkin\StoreCheckinRequest;
use App\Models\MealRegistration;
use App\Services\CheckinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class CheckinController extends Controller
{
    /** Bước 1: tra cứu suất và hiển thị thông tin đối chiếu danh tính, chưa ghi nhận nhận khay. */
    public function preview(PreviewCheckinRequest $request, CheckinService $service): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        if ($data['method'] === 'qr') {
            $meal = $service->previewQr($data['qr_token'], $request->user());
            $payload = ['message' => 'Đối chiếu danh tính rồi bấm Xác nhận phát suất.', 'meal' => $service->describe($meal)];

            return $request->expectsJson()
                ? response()->json($payload)
                : redirect()->route('kitchen.screens.show', 'checkin')->with('checkinCandidates', [$payload['meal'] + ['qr_token' => $data['qr_token']]]);
        }

        $candidates = $service->searchManual($data['employee_code'], $request->user())
            ->map(fn (MealRegistration $meal) => $service->describe($meal))->values()->all();

        return $request->expectsJson()
            ? response()->json(['candidates' => $candidates])
            : redirect()->route('kitchen.screens.show', 'checkin')->with('checkinCandidates', $candidates)->withInput();
    }

    /** Bước 2: Bếp xác nhận đúng người, hệ thống kiểm tra lại và ghi nhận một lần nhận. */
    public function store(StoreCheckinRequest $request, CheckinService $service): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $meal = match (true) {
            $data['method'] === 'qr' => $service->checkinByQr($data['qr_token'], $request->user()),
            ! empty($data['meal_id']) => $service->checkinManual((int) $data['meal_id'], $request->user(), (string) $data['reason']),
            default => $service->checkIn($request->user(), $data),
        };

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Đã xác nhận nhận suất ăn.',
                'meal' => $service->describe($meal),
            ]);
        }

        return redirect()->route('kitchen.screens.show', 'checkin')->with('success', 'Đã check-in nhân viên '.($meal->user?->full_name ?? $meal->user?->email).' ('.$meal->user?->employee_code.'). Có thể phát khay.');
    }

    public function overrideNoShow(OverrideNoShowRequest $request, MealRegistration $attendance, CheckinService $service): RedirectResponse
    {
        $service->overrideNoShow($attendance->id, $request->user(), $request->validated('reason'), null, $request->validated('override_type'));

        return back()->with('success', 'Đã ghi đè No-show. Lịch sử No-show được lưu, không cấp thêm suất hoặc QR mới.');
    }
}
