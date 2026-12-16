<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('daily_menu')) {
            foreach (DB::table('daily_menu')->orderBy('menu_date')->get() as $old) {
                if (blank($old->lunch) || DB::table('menus')->whereDate('serve_date', $old->menu_date)->where('shift', 'lunch')->exists()) {
                    continue;
                }
                $status = $old->is_expired ? 'expired' : match ($old->approval_status) {
                    'approved' => 'approved', 'pending_approval' => 'pending', 'rejected' => 'rejected', default => 'draft',
                };
                $menuId = DB::table('menus')->insertGetId([
                    'serve_date' => $old->menu_date, 'shift' => 'lunch', 'dishes' => $old->lunch,
                    'note' => $old->kitchen_notes, 'status' => $status, 'reject_reason' => $old->rejection_reason,
                    'submitted_by' => $this->existingUser($old->submitted_by), 'submitted_at' => $old->submitted_at,
                    'first_submitted_at' => $old->submitted_at, 'approval_deadline' => Carbon::parse($old->menu_date)->subDay()->setTime(8, 0),
                    'approved_by' => $this->existingUser($old->approved_by), 'approved_at' => $old->approved_at,
                    'created_at' => $old->created_at ?? now(), 'updated_at' => $old->updated_at ?? now(),
                ]);
                if ($status === 'approved') {
                    DB::table('menu_publications')->insertOrIgnore([
                        'serve_date' => $old->menu_date, 'shift' => 'lunch', 'source_menu_id' => $menuId,
                        'source_type' => 'approved', 'dishes_snapshot' => $old->lunch, 'published_at' => $old->approved_at ?? now(),
                    ]);
                }
            }
        }

        if (Schema::hasTable('meal_attendance')) {
            DB::table('meal_attendance')->where('meal_type', 'lunch')->orderBy('id')->chunkById(100, function ($records): void {
                foreach ($records as $old) {
                    DB::transaction(function () use ($old): void {
                        if (! $this->existingUser($old->user_id)) {
                            return;
                        }
                        if (DB::table('audit_logs')->where('action', 'import_legacy_meal')->where('before_data->legacy_id', $old->id)->exists()) {
                            return;
                        }
                        $status = in_array($old->status, ['registered', 'checked_in', 'no_show', 'cancelled', 'transferred'], true) ? $old->status : 'cancelled';
                        $conflicting = DB::table('meal_registrations')->where('user_id', $old->user_id)
                            ->whereDate('serve_date', $old->meal_date)->where('shift', 'lunch')
                            ->whereIn('status', ['registered', 'checked_in', 'no_show'])->exists();
                        if ($conflicting && in_array($status, ['registered', 'checked_in', 'no_show'], true)) {
                            return;
                        }
                        $mealId = DB::table('meal_registrations')->insertGetId([
                            'user_id' => $old->user_id, 'serve_date' => $old->meal_date, 'shift' => 'lunch',
                            'status' => $status, 'source' => 'self', 'is_subsidized' => $status === 'checked_in',
                            'qr_token' => $status === 'registered' ? 'QR-'.Str::upper(Str::random(24)) : null,
                            'qr_expires_at' => $status === 'registered' ? Carbon::parse($old->meal_date)->endOfDay() : null,
                            'cancelled_at' => $old->cancel_time, 'created_at' => $old->registration_time ?? now(), 'updated_at' => now(),
                        ]);
                        if ($status === 'checked_in') {
                            DB::table('meal_checkins')->insert([
                                'meal_registration_id' => $mealId, 'method' => 'manual', 'reason' => 'Chuyển lịch sử từ hệ thống cũ.',
                                'is_override' => false, 'checked_at' => $old->check_in_time ?? Carbon::parse($old->meal_date)->setTime(11, 30),
                                'created_at' => now(), 'updated_at' => now(),
                            ]);
                        }
                        DB::table('audit_logs')->insert([
                            'entity_type' => 'meal_registration', 'entity_id' => $mealId, 'action' => 'import_legacy_meal',
                            'actor_id' => null, 'note' => 'Chuyển lịch sử suất ăn từ dữ liệu cũ.',
                            'before_data' => json_encode(['legacy_id' => $old->id]),
                            'after_data' => json_encode(['user_id' => $old->user_id, 'serve_date' => $old->meal_date, 'shift' => 'lunch', 'status' => $status]),
                            'created_at' => $old->registration_time ?? now(),
                        ]);
                    });
                }
            });
        }

        if (Schema::hasTable('meal_complaints')) {
            foreach (DB::table('meal_complaints')->orderBy('id')->get() as $old) {
                $meal = DB::table('meal_registrations')->where('user_id', $old->user_id)->whereDate('serve_date', $old->meal_date)->where('status', 'checked_in')->first();
                if (! $meal || DB::table('feedbacks')->where('meal_registration_id', $meal->id)->exists()) {
                    continue;
                }
                DB::table('feedbacks')->insert([
                    'meal_registration_id' => $meal->id, 'user_id' => $old->user_id, 'category' => $old->complaint_type,
                    'content' => $old->content ?: $old->description ?: 'Phản hồi từ dữ liệu cũ.',
                    'status' => $old->status === 'resolved' ? 'resolved' : 'pending',
                    'reply_content' => $old->response_note, 'replied_at' => $old->resolved_date,
                    'created_at' => $old->created_date ?? $old->created_at ?? now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Preserve imported business history. Original tables are retained for reconciliation.
    }

    private function existingUser(?int $id): ?int
    {
        return $id && DB::table('users')->where('id', $id)->exists() ? $id : null;
    }
};
