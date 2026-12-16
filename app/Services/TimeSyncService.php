<?php

namespace App\Services;

use App\Models\Feedback;
use App\Models\MealRegistration;
use App\Models\MealTransfer;
use App\Models\ServiceCalendar;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Waitlist;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TimeSyncService
{
    public function __construct(
        protected NotificationService $notifications,
        protected AuditLogService $auditLog
    ) {}

    /**
     * Idempotent time-based state synchronization (N2).
     * Safe to call on every relevant page/API access without cron.
     */
    public function syncTimeBasedStatuses(?Carbon $now = null): void
    {
        $now = $now ?? now();

        $this->syncNoShowMeals($now);
        $this->snapshotMealCounts($now);
        $this->expireTransfersAndWaitlists($now);
        $this->escalateOverdueFeedbacks($now);
    }

    public function getShiftStartTime(Carbon $date): Carbon
    {
        $shiftTime = SystemSetting::getValue('lunch_shift_start', '11:30');

        return Carbon::parse($date->toDateString().' '.$shiftTime);
    }

    protected function syncNoShowMeals(Carbon $now): void
    {
        $distributionMinutes = (int) SystemSetting::getValue('distribution_minutes', '60');

        $candidates = MealRegistration::where('status', MealRegistration::STATUS_REGISTERED)
            ->where('shift', 'lunch')
            ->whereDate('serve_date', '<=', $now->toDateString())
            ->get();

        foreach ($candidates as $meal) {
            $shiftStart = $this->getShiftStartTime(Carbon::parse($meal->serve_date));
            $noShowCutoff = $shiftStart->copy()->addMinutes($distributionMinutes);

            if ($now->greaterThan($noShowCutoff)) {
                DB::transaction(function () use ($meal) {
                    $locked = MealRegistration::where('id', $meal->id)->lockForUpdate()->first();
                    if (! $locked || $locked->status !== MealRegistration::STATUS_REGISTERED) {
                        return;
                    }

                    $locked->update([
                        'status' => MealRegistration::STATUS_NO_SHOW,
                        'qr_token' => null,
                        'qr_expires_at' => null,
                        'is_subsidized' => false,
                    ]);

                    $this->notifications->send(
                        $locked->user_id,
                        'meal_no_show',
                        'Suất ăn chuyển trạng thái No-show',
                        'Suất ăn ngày '.$locked->serve_date->format('d/m/Y').' đã chuyển sang No-show do quá thời gian check-in.',
                        'meal_'.$locked->id
                    );

                    $this->auditLog->log(
                        'meal_registration',
                        $locked->id,
                        'auto_no_show',
                        null,
                        'Tự động chuyển No-show sau +60 phút',
                        ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $locked->user_id, 'serve_date' => $locked->serve_date->toDateString()],
                        ['status' => MealRegistration::STATUS_NO_SHOW, 'user_id' => $locked->user_id, 'serve_date' => $locked->serve_date->toDateString(), 'shift' => $locked->shift],
                    );
                });
            }
        }
    }

    protected function snapshotMealCounts(Carbon $now): void
    {
        $cutoffTime = SystemSetting::getValue('cutoff_time', '08:00');
        $dates = MealRegistration::query()
            ->where('shift', 'lunch')
            ->whereDate('serve_date', '<=', $now->toDateString())
            ->distinct()
            ->pluck('serve_date');

        foreach ($dates as $date) {
            $dateString = Carbon::parse($date)->toDateString();
            $cutoff = Carbon::parse($dateString.' '.$cutoffTime);
            if (! $now->greaterThan($cutoff)) {
                continue;
            }

            DB::transaction(function () use ($dateString): void {
                $calendar = ServiceCalendar::query()->whereDate('date', $dateString)->first();
                $calendar ??= ServiceCalendar::create(['date' => $dateString, 'is_open' => true]);
                $calendar = ServiceCalendar::query()->whereKey($calendar->id)->lockForUpdate()->firstOrFail();

                if ($calendar->meal_count_closed_at !== null) {
                    return;
                }

                $plannedMealCount = MealRegistration::query()
                    ->whereDate('serve_date', $dateString)
                    ->where('shift', 'lunch')
                    ->whereIn('status', [
                        MealRegistration::STATUS_REGISTERED,
                        MealRegistration::STATUS_CHECKED_IN,
                        MealRegistration::STATUS_NO_SHOW,
                    ])
                    ->count();

                $calendar->update([
                    'planned_meal_count' => $plannedMealCount,
                    'meal_count_closed_at' => now(),
                ]);
            });
        }
    }

    protected function expireTransfersAndWaitlists(Carbon $now): void
    {
        $expiredTransfers = MealTransfer::query()
            ->with(['fromUser', 'toUser'])
            ->whereIn('status', [MealTransfer::STATUS_WAITING, MealTransfer::STATUS_PENDING_ACCEPT])
            ->where('expires_at', '<=', $now)
            ->get();

        foreach ($expiredTransfers as $transfer) {
            DB::transaction(function () use ($transfer, $now): void {
                $lockedTransfer = MealTransfer::query()->whereKey($transfer->id)->lockForUpdate()->first();

                if (! $lockedTransfer || ! in_array($lockedTransfer->status, [MealTransfer::STATUS_WAITING, MealTransfer::STATUS_PENDING_ACCEPT], true) || $lockedTransfer->expires_at->isAfter($now)) {
                    return;
                }

                $lockedTransfer->update([
                    'status' => MealTransfer::STATUS_EXPIRED,
                    'responded_at' => $now,
                ]);

                $this->notifications->send(
                    $lockedTransfer->from_user_id,
                    'transfer_expired',
                    'Yêu cầu nhượng suất đã hết hạn',
                    'Yêu cầu nhượng suất không hoàn tất trước giờ bắt đầu ca; suất ăn vẫn thuộc bạn.',
                    'transfer_expired_'.$lockedTransfer->id
                );

                if ($lockedTransfer->to_user_id) {
                    $this->notifications->send(
                        $lockedTransfer->to_user_id,
                        'transfer_invite_expired',
                        'Lời mời nhận suất đã hết hạn',
                        'Lời mời nhận suất đã hết hạn do chưa được xác nhận trước giờ bắt đầu ca.',
                        'transfer_invite_expired_'.$lockedTransfer->id
                    );
                }

                $this->auditLog->log('meal_transfer', $lockedTransfer->id, 'expire_transfer', null, 'Hết hạn tại giờ bắt đầu ca.');
            });
        }

        $waitingList = Waitlist::where('status', Waitlist::STATUS_WAITING)
            ->whereDate('serve_date', '<=', $now->toDateString())
            ->get();

        foreach ($waitingList as $item) {
            $shiftStart = $this->getShiftStartTime(Carbon::parse($item->serve_date));
            if ($now->greaterThanOrEqualTo($shiftStart)) {
                DB::transaction(function () use ($item): void {
                    $locked = Waitlist::query()->whereKey($item->id)->lockForUpdate()->first();
                    if (! $locked || $locked->status !== Waitlist::STATUS_WAITING) {
                        return;
                    }

                    $locked->update(['status' => Waitlist::STATUS_EXPIRED]);
                    $this->notifications->send(
                        $locked->user_id,
                        'waitlist_expired',
                        'Danh sách chờ đã hết hạn',
                        'Bạn chưa được ghép suất trước giờ bắt đầu ca.',
                        'waitlist_expired_'.$locked->id
                    );
                    $this->auditLog->log('waitlist', $locked->id, 'expire_waitlist', null, 'Hết hạn tại giờ bắt đầu ca.');
                });
            }
        }
    }

    protected function escalateOverdueFeedbacks(Carbon $now): void
    {
        $escalateDays = (int) SystemSetting::getValue('feedback_auto_escalate_days', '2');
        $cutoff = $now->copy()->subDays($escalateDays);

        $overdue = Feedback::where('status', Feedback::STATUS_PENDING)
            ->where('created_at', '<=', $cutoff)
            ->get();

        foreach ($overdue as $feedback) {
            DB::transaction(function () use ($feedback, $now, $escalateDays): void {
                $lockedFeedback = Feedback::query()->whereKey($feedback->id)->lockForUpdate()->first();
                if (! $lockedFeedback || $lockedFeedback->status !== Feedback::STATUS_PENDING || $lockedFeedback->created_at->gt($now->copy()->subDays($escalateDays))) {
                    return;
                }

                $reason = 'Tự động chuyển Admin sau '.$escalateDays.' ngày chưa xử lý';
                $lockedFeedback->update([
                    'status' => Feedback::STATUS_ESCALATED_ADMIN,
                    'escalated_at' => $now,
                    'escalate_reason' => $reason,
                ]);
                $this->notifications->notifyRole(
                    User::ROLE_ADMIN,
                    'feedback_escalated',
                    'Phản hồi quá hạn chuyển Admin',
                    'Phản hồi #'.$lockedFeedback->id.' đã được tự động chuyển lên Admin.',
                    'feedback_'.$lockedFeedback->id
                );
                $this->auditLog->log('feedback', $lockedFeedback->id, 'auto_escalate_feedback', null, $reason);
            });
        }
    }
}
