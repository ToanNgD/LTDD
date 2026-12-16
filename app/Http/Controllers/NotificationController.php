<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        protected NotificationService $notifications
    ) {}

    public function index(Request $request): JsonResponse
    {
        $items = $request->user()
            ->appNotifications()
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        return response()->json([
            'unread_count' => $request->user()->appNotifications()->where('is_read', false)->count(),
            'items' => $items,
        ]);
    }

    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $this->notifications->markAsRead($id, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $this->notifications->markAllAsRead($request->user()->id);

        return response()->json(['ok' => true]);
    }
}
