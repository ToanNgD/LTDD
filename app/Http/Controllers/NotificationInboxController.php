<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationInboxController extends Controller
{
    public function index(Request $request, NotificationService $notifications): View
    {
        return view('notifications.index', [
            'notifications' => $notifications->allForUser($request->user()),
            'unreadCount' => $notifications->unreadCountFor($request->user()),
        ]);
    }

    public function markRead(Request $request, NotificationService $notifications): RedirectResponse
    {
        $data = $request->validate(['notification_id' => ['nullable', 'integer', 'min:1']]);
        if (isset($data['notification_id'])) {
            $notifications->markAsRead((int) $data['notification_id'], $request->user()->id);
        } else {
            $notifications->markAllAsRead($request->user()->id);
        }

        return back()->with('success', 'Đã cập nhật trạng thái thông báo.');
    }
}
