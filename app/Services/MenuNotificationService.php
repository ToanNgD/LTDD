<?php

namespace App\Services;

use App\Models\MenuNotification;
use App\Models\User;
use Illuminate\Support\Collection;

class MenuNotificationService
{
    public function forUser(User $user, int $limit = 20): Collection
    {
        $role = $this->roleFor($user);

        return MenuNotification::query()
            ->where(function ($query) use ($user, $role) {
                $query->where('recipient_id', $user->id)
                    ->orWhere(function ($query) use ($role) {
                        $query->whereNull('recipient_id')
                            ->whereIn('recipient_role', [$role, 'all']);
                    });
            })
            ->latest('created_at')
            ->limit($limit)
            ->get();
    }

    public function notify(string $role, string $type, string $title, string $message, ?string $date = null, ?int $menuId = null, ?int $recipientId = null): void
    {
        MenuNotification::create([
            'recipient_role' => $role,
            'recipient_id' => $recipientId,
            'menu_id' => $menuId,
            'menu_date' => $date,
            'notif_type' => $type,
            'title' => $title,
            'message' => $message,
        ]);
    }

    public function markRead(User $user, ?int $notificationId = null): void
    {
        $role = $this->roleFor($user);
        $query = MenuNotification::query()->where(function ($query) use ($user, $role) {
            $query->where('recipient_id', $user->id)
                ->orWhere(function ($query) use ($role) {
                    $query->whereNull('recipient_id')
                        ->whereIn('recipient_role', [$role, 'all']);
                });
        });

        if ($notificationId !== null) {
            $query->whereKey($notificationId);
        }

        $query->update(['is_read' => true]);
    }

    private function roleFor(User $user): string
    {
        if ($user->hasRole('admin')) {
            return 'admin';
        }
        if ($user->hasRole('kitchen_staff')) {
            return 'kitchen_staff';
        }

        return 'employee';
    }
}
