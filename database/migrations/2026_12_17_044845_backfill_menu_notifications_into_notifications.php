<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('menu_notifications') || ! Schema::hasTable('notifications') || ! Schema::hasTable('users')) {
            return;
        }

        DB::table('menu_notifications')->orderBy('id')->chunkById(100, function ($legacyNotifications): void {
            foreach ($legacyNotifications as $legacyNotification) {
                $recipients = DB::table('users')->select('id');

                if ($legacyNotification->recipient_id !== null) {
                    $recipients->where('id', $legacyNotification->recipient_id);
                } elseif ($legacyNotification->recipient_role !== 'all') {
                    $roles = match ($legacyNotification->recipient_role) {
                        'employee' => ['employee', 'student'],
                        'kitchen_staff' => ['kitchen_staff', 'kitchen'],
                        default => [$legacyNotification->recipient_role],
                    };
                    $recipients->whereIn('role', $roles);
                }

                foreach ($recipients->pluck('id') as $userId) {
                    $refId = 'legacy_menu_notification_'.$legacyNotification->id;
                    $alreadyCopied = DB::table('notifications')
                        ->where('user_id', $userId)
                        ->where('type', $legacyNotification->notif_type)
                        ->where('ref_id', $refId)
                        ->exists();

                    if ($alreadyCopied) {
                        continue;
                    }

                    DB::table('notifications')->insert([
                        'user_id' => $userId,
                        'type' => $legacyNotification->notif_type,
                        'ref_id' => $refId,
                        'title' => $legacyNotification->title,
                        'message' => $legacyNotification->message,
                        'is_read' => $legacyNotification->is_read,
                        'created_at' => $legacyNotification->created_at,
                        'read_at' => $legacyNotification->is_read ? $legacyNotification->created_at : null,
                    ]);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep copied notifications so reversing this migration cannot remove user-visible history.
    }
};
