<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;

class NotificationService
{
    public function forUser(User $user, int $limit = 50): Collection
    {
        return Notification::query()->where('user_id', $user->id)->latest('created_at')->limit($limit)->get();
    }

    public function allForUser(User $user): Collection
    {
        return Notification::query()->where('user_id', $user->id)->latest('created_at')->get();
    }

    public function unreadCountFor(User $user): int
    {
        return Notification::query()->where('user_id', $user->id)->where('is_read', false)->count();
    }

    /**
     * Send an internal bell notification, deduplicating by (user_id, type, ref_id) when ref_id is provided.
     */
    public function send(int $userId, string $type, string $title, string $message, ?string $refId = null): ?Notification
    {
        if ($refId !== null) {
            $exists = Notification::where('user_id', $userId)
                ->where('type', $type)
                ->where('ref_id', $refId)
                ->exists();
            if ($exists) {
                return null;
            }
        }

        return Notification::create([
            'user_id' => $userId,
            'type' => $type,
            'ref_id' => $refId,
            'title' => $title,
            'message' => $message,
            'is_read' => false,
            'created_at' => now(),
        ]);
    }

    public function notifyRole(string $role, string $type, string $title, string $message, ?string $refId = null): void
    {
        $userIds = User::where('role', $role)->where('status', User::STATUS_ACTIVE)->pluck('id');
        foreach ($userIds as $userId) {
            $this->send($userId, $type, $title, $message, $refId);
        }
    }

    public function markAsRead(int $notificationId, int $userId): bool
    {
        return Notification::where('id', $notificationId)
            ->where('user_id', $userId)
            ->update(['is_read' => true, 'read_at' => now()]) > 0;
    }

    public function markAllAsRead(int $userId): int
    {
        return Notification::where('user_id', $userId)
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);
    }
}
