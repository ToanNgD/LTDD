<?php

namespace App\Http\Controllers;

use App\Services\ServiceCalendarService;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** UC-2.3 / TKH16: cấu hình lịch phục vụ theo ngày, khoảng ngày hoặc theo thứ trong tuần. */
class ServiceCalendarController extends Controller
{
    public function index(Request $request, ServiceCalendarService $service): View
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = Carbon::parse(($data['month'] ?? now()->format('Y-m')).'-01');

        return view('admin.service-calendar', [
            'month' => $month,
            'days' => $service->month($month),
        ]);
    }

    public function update(Request $request, ServiceCalendarService $service): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:range,weekly'],
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'is_open' => ['required_if:mode,range', 'nullable', 'boolean'],
            'open_weekdays' => ['required_if:mode,weekly', 'nullable', 'array'],
            'open_weekdays.*' => ['integer', 'between:1,7'],
            'note' => ['nullable', 'string', 'max:255'],
            'confirmed' => ['accepted'],
        ], [
            'date_to.after_or_equal' => 'Ngày kết thúc phải sau hoặc bằng ngày bắt đầu.',
            'confirmed.accepted' => 'Vui lòng xác nhận thao tác lưu cấu hình.',
            'open_weekdays.required_if' => 'Chọn ít nhất một thứ phục vụ.',
        ]);
        $to = $data['date_to'] ?? $data['date_from'];
        if ($data['mode'] === 'weekly') {
            $result = $service->applyWeeklyPattern($request->user(), $data['date_from'], $to, array_map('intval', $data['open_weekdays']), $data['note'] ?? null);
        } else {
            $dates = collect(CarbonPeriod::create($data['date_from'], $to))->map(fn ($day) => $day->toDateString())->all();
            $result = $service->apply($request->user(), $dates, (bool) $data['is_open'], $data['note'] ?? null);
        }

        return redirect()->route('admin.service-calendar.index', ['month' => Carbon::parse($data['date_from'])->format('Y-m')])
            ->with('success', 'Đã lưu cấu hình lịch phục vụ: '.$result['changed'].' ngày thay đổi'.($result['cancelled'] > 0 ? ', hủy '.$result['cancelled'].' suất bị ảnh hưởng (không tính phạt, đã thông báo).' : '.'));
    }
}
