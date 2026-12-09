<?php

namespace App\Http\Controllers;

use App\Http\Requests\Menus\ApproveDailyMenuRequest;
use App\Http\Requests\Menus\RejectDailyMenuRequest;
use App\Http\Requests\Menus\StoreDailyMenuRequest;
use App\Services\DailyMenuService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function store(StoreDailyMenuRequest $request, DailyMenuService $service): RedirectResponse
    {
        $service->saveDraft($request->user(), $request->validated());

        return back()->with('success', 'Đã lưu thực đơn ở trạng thái nháp.');
    }

    public function submit(Request $request, string $date, DailyMenuService $service): RedirectResponse
    {
        $service->submit($date, $request->user());

        return back()->with('success', 'Đã gửi thực đơn chờ quản trị viên duyệt.');
    }

    public function approve(ApproveDailyMenuRequest $request, string $date, DailyMenuService $service): RedirectResponse
    {
        $approved = $service->approve($date, $request->user(), $request->validated());

        return back()->with('success', $approved ? 'Đã duyệt thực đơn.' : 'Đã lưu ghi chú cho thực đơn quá hạn.');
    }

    public function reject(RejectDailyMenuRequest $request, string $date, DailyMenuService $service): RedirectResponse
    {
        $service->reject($date, $request->user(), $request->validated());

        return back()->with('success', 'Đã từ chối thực đơn và lưu lý do.');
    }
}
