<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\MenuChangeRequest;
use App\Services\MenuService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** UC-3.7 Đề xuất điều chỉnh thực đơn đã duyệt, UC-3.8 Xử lý đề xuất điều chỉnh (TD07, TD10). */
class MenuChangeRequestController extends Controller
{
    public function store(Request $request, Menu $menu, MenuService $service): RedirectResponse
    {
        $data = $request->validate([
            'proposed_dishes' => ['nullable', 'string', 'max:5000'],
            'proposed_note' => ['nullable', 'string', 'max:2000'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'original_dishes' => ['nullable', 'string', 'max:5000'],
        ]);
        $service->requestChange($menu, $request->user(), $data);

        return back()->with('success', 'Gửi đề xuất điều chỉnh thực đơn thành công.');
    }

    public function review(Request $request, MenuChangeRequest $changeRequest, MenuService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $result = $service->reviewChange($changeRequest, $request->user(), $data['decision'] === 'approve', $data['review_note'] ?? null);

        return back()->with($result->status === MenuChangeRequest::STATUS_APPROVED || ($data['decision'] === 'reject' && $result->reviewed_by === $request->user()->id) ? 'success' : 'warning', match (true) {
            $result->status === MenuChangeRequest::STATUS_APPROVED => 'Phê duyệt đề xuất điều chỉnh thực đơn thành công.',
            $result->status === MenuChangeRequest::STATUS_EXPIRED => 'Đã hết thời hạn xử lý đề xuất điều chỉnh thực đơn.',
            $result->reviewed_by === $request->user()->id => 'Từ chối đề xuất điều chỉnh thành công.',
            default => 'Thực đơn đang áp dụng đã thay đổi. Đề xuất điều chỉnh không còn phù hợp.',
        });
    }
}
