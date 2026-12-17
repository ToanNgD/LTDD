<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;

class HeaderNotificationService
{
    public function latestFor(User $user, int $limit = 5): Collection
    {
        return Notification::query()->where('user_id', $user->id)
            ->latest('created_at')->limit($limit)->get()
            ->map(fn (Notification $notification) => $this->format($notification));
    }

    public function unreadCountFor(User $user): int
    {
        return Notification::query()->where('user_id', $user->id)->where('is_read', false)->count();
    }

    public function markReadAndGetDestination(User $user, int $id): string
    {
        $notification = Notification::query()->where('user_id', $user->id)->findOrFail($id);
        $notification->update(['is_read' => true, 'read_at' => now()]);

        return $this->destinationFor($user, $notification->type);
    }

    private function format(Notification $notification): array
    {
        $type = $notification->type;

        return [
            'id' => $notification->id,
            'type' => $type,
            'title' => $notification->title,
            'message' => $notification->message,
            'is_read' => (bool) $notification->is_read,
            'created_at' => $notification->created_at,
            'icon' => $this->iconFor($type),
        ];
    }

    private function destinationFor(User $user, string $type): string
    {
        if ($type === 'menu_changed') {
            return route('employee.screens.show', 'menu');
        }
        if (in_array($type, ['menu_submitted', 'menu_change_requested', 'menu_fallback', 'menu_missing', 'menu_deadline_reminder', 'menu_late_warning'], true)
            || str_starts_with($type, 'menu_change_')) {
            return $user->hasRole('admin', 'admin_limited') ? route('admin.menu-approvals') : route('kitchen.screens.show', 'recent-menus');
        }
        if (in_array($type, ['menu_approved', 'menu_rejected', 'menu_expired'], true)) {
            return route('kitchen.screens.show', 'recent-menus');
        }
        if (str_starts_with($type, 'transfer_') || str_starts_with($type, 'waitlist_')) {
            return route('employee.screens.show', 'transfers');
        }
        if ($type === 'feedback_new') {
            return $user->hasRole('admin') ? route('admin.complaints.index') : route('kitchen.feedbacks.index');
        }
        if ($type === 'feedback_replied') {
            return route('employee.screens.show', 'complaints');
        }
        if (in_array($type, ['feedback_escalated', 'feedback_overdue'], true)) {
            return route('admin.complaints.index');
        }
        if ($type === 'meal_no_show' || $type === 'meal_no_show_overridden' || str_starts_with($type, 'meal_cancelled')) {
            return route('employee.meals.history');
        }

        return $user->hasRole('admin')
            ? route('admin.dashboard')
            : ($user->hasRole('kitchen_staff') ? route('kitchen.dashboard') : route('employee.dashboard'));
    }

    private function iconFor(string $type): string
    {
        return match (true) {
            str_starts_with($type, 'menu_') => 'bi-journal-check',
            str_starts_with($type, 'transfer_'), str_starts_with($type, 'waitlist_') => 'bi-arrow-left-right',
            str_starts_with($type, 'feedback_') => 'bi-chat-square-text',
            $type === 'meal_no_show' => 'bi-calendar-x',
            default => 'bi-bell',
        };
    }
}
