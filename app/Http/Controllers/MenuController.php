<?php

namespace App\Http\Controllers;

use App\Http\Requests\Menus\ApproveMenuRequest;
use App\Http\Requests\Menus\RejectMenuRequest;
use App\Http\Requests\Menus\StoreMenuRequest;
use App\Services\MenuService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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
            'menu_date' => ['nullable', 'date_format:Y-m-d'],
            'dishes' => ['nullable', 'string', 'max:5000'],
            'kitchen_notes' => ['nullable', 'string', 'max:5000'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ]);
        $menu = $service->updateDraft($date, $request->user(), $data);

        return redirect()->route('kitchen.screens.show', ['screen' => 'menu', 'edit_date' => $menu->serve_date->toDateString()])
            ->with('success', 'Đã cập nhật thực đơn ngày '.$menu->serve_date->format('d/m/Y').' ở trạng thái Nháp.');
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

    /** TD03: duyệt một hoặc nhiều ngày, báo kết quả từng ngày. */
    public function approveBatch(Request $request, MenuService $service): RedirectResponse
    {
        $data = $request->validate(['dates' => ['required', 'array', 'min:1'], 'dates.*' => ['date_format:Y-m-d']], ['dates.required' => 'Chọn ít nhất một thực đơn để duyệt.']);
        $results = $service->approveMany($data['dates'], $request->user());
        $lines = collect($results)->map(fn (array $result, string $date) => Carbon::parse($date)->format('d/m/Y').': '.$result['message']);
        $allOk = collect($results)->every(fn (array $result) => $result['ok']);

        return back()->with($allOk ? 'success' : 'warning', 'Kết quả duyệt — '.$lines->implode('; ').'.');
    }

    public function reject(RejectMenuRequest $request, string $date, MenuService $service): RedirectResponse
    {
        $service->reject($date, $request->user(), $request->validated());

        return back()->with('success', 'Đã từ chối thực đơn và lưu lý do.');
    }
}
