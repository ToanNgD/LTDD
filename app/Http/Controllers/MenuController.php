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

    /** UC-3.3: lưu chỉnh sửa ở Nháp; chọn "Gửi duyệt" thì lưu rồi mở hộp thoại xác nhận gửi duyệt (Luồng con 5). */
    public function update(Request $request, string $date, MenuService $service): RedirectResponse
    {
        $data = $request->validate([
            'menu_date' => ['nullable', 'date_format:Y-m-d'],
            'dishes' => ['nullable', 'string', 'max:5000'],
            'kitchen_notes' => ['nullable', 'string', 'max:5000'],
            'intent' => ['nullable', 'in:save,submit'],
        ]);
        $menu = $service->updateDraft($date, $request->user(), $data);
        $redirect = redirect()->route('kitchen.screens.show', 'menu');

        return ($data['intent'] ?? 'save') === 'submit'
            ? $redirect->with('menu_confirm_dates', [$menu->serve_date->toDateString()])
                ->with('info', 'Đã lưu thực đơn ngày '.$menu->serve_date->format('d/m/Y').' ở trạng thái Nháp. Kiểm tra và xác nhận gửi duyệt.')
            : $redirect->with('success', 'Chỉnh sửa thực đơn thành công.');
    }

    /** UC-3.4 bước 5–9: gửi duyệt các ngày Bếp đã xác nhận; kết quả từng ngày. */
    public function submitBatch(Request $request, MenuService $service): RedirectResponse
    {
        $data = $request->validate(['dates' => ['required', 'array', 'min:1', 'max:31'], 'dates.*' => ['date_format:Y-m-d']], ['dates.required' => 'Chọn ít nhất một thực đơn để gửi duyệt.']);

        return $this->submitResults($service->submitMany($data['dates'], $request->user()));
    }

    public function submit(Request $request, string $date, MenuService $service): RedirectResponse
    {
        return $this->submitResults($service->submitMany([$date], $request->user()));
    }

    public function approve(ApproveMenuRequest $request, string $date, MenuService $service): RedirectResponse
    {
        $service->approve($date, $request->user(), $request->validated('version'));

        return back()->with('success', 'Phê duyệt thực đơn ngày '.Carbon::parse($date)->format('d/m/Y').' thành công.');
    }

    /** TD03: duyệt một hoặc nhiều ngày, báo kết quả từng ngày. */
    public function approveBatch(Request $request, MenuService $service): RedirectResponse
    {
        $data = $request->validate([
            'dates' => ['required', 'array', 'min:1'],
            'dates.*' => ['date_format:Y-m-d'],
            'versions' => ['nullable', 'array'],
            'versions.*' => ['nullable', 'string', 'max:40'],
        ], ['dates.required' => 'Chọn ít nhất một thực đơn để duyệt.']);
        $results = $service->approveMany($data['dates'], $request->user(), array_filter($data['versions'] ?? [], 'is_string'));
        $lines = collect($results)->map(fn (array $result, string $date) => Carbon::parse($date)->format('d/m/Y').': '.$result['message']);
        $allOk = collect($results)->every(fn (array $result) => $result['ok']);

        return back()->with($allOk ? 'success' : 'warning', 'Kết quả phê duyệt – '.$lines->implode('; ').'.');
    }

    public function reject(RejectMenuRequest $request, string $date, MenuService $service): RedirectResponse
    {
        $service->reject($date, $request->user(), $request->validated());

        return back()->with('success', 'Từ chối thực đơn thành công.');
    }

    /** @param  array<string, array{ok: bool, message: string}>  $results */
    private function submitResults(array $results): RedirectResponse
    {
        $rows = collect($results)->map(fn (array $result, string $date) => ['date' => $date, 'ok' => $result['ok'], 'message' => $result['message']])->values()->all();
        $okCount = collect($results)->where('ok', true)->count();
        $failCount = count($results) - $okCount;
        $message = match (true) {
            $failCount === 0 => 'Gửi duyệt thành công '.$okCount.' thực đơn; Admin đã nhận thông báo.',
            $okCount === 0 => 'Chưa gửi duyệt được thực đơn nào; các thực đơn giữ nguyên trạng thái Nháp.',
            default => 'Đã gửi duyệt '.$okCount.' thực đơn; '.$failCount.' thực đơn chưa gửi được và giữ trạng thái Nháp.',
        };

        return redirect()->route('kitchen.screens.show', 'menu')->with('menu_results', $rows)->with($failCount === 0 ? 'success' : 'warning', $message);
    }
}
