<?php

namespace App\Http\Controllers;

use App\Http\Requests\Menus\ApproveMenuRequest;
use App\Http\Requests\Menus\RejectMenuRequest;
use App\Http\Requests\Menus\StoreMenuRequest;
use App\Services\MenuService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function store(StoreMenuRequest $request, MenuService $service): RedirectResponse
    {
        $service->saveDraft($request->user(), $request->validated());

        return back()->with('success', 'Đã lưu thực đơn ở trạng thái nháp.');
    }

    public function update(Request $request, string $date, MenuService $service): RedirectResponse
    {
        $data = $request->validate([
            'dishes' => ['nullable', 'string', 'max:5000'],
            'kitchen_notes' => ['nullable', 'string', 'max:5000'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ]);
        $service->updateDraft($date, $request->user(), $data);

        return back()->with('success', 'Đã cập nhật thực đơn ở trạng thái Nháp.');
    }

    public function submit(Request $request, string $date, MenuService $service): RedirectResponse
    {
        $service->submit($date, $request->user());

        return back()->with('success', 'Đã gửi thực đơn chờ quản trị viên duyệt.');
    }

    public function approve(ApproveMenuRequest $request, string $date, MenuService $service): RedirectResponse
    {
        $service->approve($date, $request->user());

        return back()->with('success', 'Đã duyệt thực đơn.');
    }

    public function reject(RejectMenuRequest $request, string $date, MenuService $service): RedirectResponse
    {
        $service->reject($date, $request->user(), $request->validated());

        return back()->with('success', 'Đã từ chối thực đơn và lưu lý do.');
    }
}
