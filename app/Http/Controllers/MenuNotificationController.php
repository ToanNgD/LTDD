<?php

namespace App\Http\Controllers;

use App\Services\MenuNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MenuNotificationController extends Controller
{
    public function index(Request $request, MenuNotificationService $service): View
    {
        return view('menus.notifications', ['notifications' => $service->forUser($request->user())]);
    }

    public function markRead(Request $request, MenuNotificationService $service): RedirectResponse
    {
        $data = $request->validate([
            'notification_id' => ['nullable', 'integer'],
        ]);
        $service->markRead($request->user(), $data['notification_id'] ?? null);

        return back()->with('success', 'Đã cập nhật trạng thái thông báo.');
    }
}
