<?php

namespace App\Http\Controllers;

use App\Http\Requests\Notices\StoreNoticeRequest;
use App\Http\Requests\Notices\UpdateNoticeRequest;
use App\Models\Notice;
use App\Services\NoticeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class NoticeController extends Controller
{
    public function index(NoticeService $service): View
    {
        return view('admin.notices', ['notices' => $service->all()]);
    }

    public function store(StoreNoticeRequest $request, NoticeService $service): RedirectResponse
    {
        $service->create($request->user(), $request->validated());

        return back()->with('success', 'Đã đăng thông báo.');
    }

    public function update(UpdateNoticeRequest $request, Notice $notice, NoticeService $service): RedirectResponse
    {
        $service->update($notice, $request->validated());

        return back()->with('success', 'Đã cập nhật thông báo.');
    }

    public function destroy(Notice $notice, NoticeService $service): RedirectResponse
    {
        $service->delete($notice);

        return back()->with('success', 'Đã xóa thông báo.');
    }
}
