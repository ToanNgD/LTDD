<?php

namespace App\Services;

use App\Models\Feedback;
use App\Models\MealRegistration;
use App\Models\MealTransfer;
use App\Models\ServiceCalendar;
use App\Models\User;
use App\Models\Waitlist;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TimeSyncService
{
    public function __construct(
        protected NotificationService $notifications,
        protected AuditLogService $auditLog,
        protected SettingsService $settings,
        protected WorkingDayService $workingDays,
    ) {}

    /**
     * Đồng bộ các trạng thái phụ thuộc thời gian (HT04, NS01). Gọi lặp lại an toàn, không cần tác vụ nền.
     * Thứ tự: đóng nhượng/chờ hết hạn → No-show → lưu số chốt → phản hồi → hạn thực đơn.
     */
    public function syncTimeBasedStatuses(?Carbon $now = null): void
    {
        $now = $now ?? now();

        $this->expireTransfersAndWaitlists($now);
        $this->syncNoShowMeals($now);
        $this->snapshotMealCounts($now);
        $this->escalateOverdueFeedbacks($now);
        app(MenuService::class)->syncDeadlines($now);
    }

    public function getShiftStartTime(Carbon $date): Carbon
    {
        return $this->settings->shiftStartAt($date);
    }

    public function getDistributionEndTime(Carbon $date): Carbon
    {
        return $this->settings->distributionEndAt($date);
    }

    protected function syncNoShowMeals(Carbon $now): void
    {
        $candidates = MealRegistration::where('status', MealRegistration::STATUS_REGISTERED)
            ->where('shift', 'lunch')
            ->whereDate('serve_date', '<=', $now->toDateString())
            ->get();

        foreach ($candidates as $meal) {
            $noShowCutoff = $this->settings->distributionEndAt(Carbon::parse($meal->serve_date));
            if (! $now->greaterThan($noShowCutoff)) {
                continue;
            }

            DB::transaction(function () use ($meal, $now): void {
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
                    'Suất ăn ngày '.$locked->serve_date->format('d/m/Y').' đã chuyển sang No-show do quá thời gian nhận suất.',
                    'meal_'.$locked->id
                );

                $this->auditLog->log(
                    'meal_registration',
                    $locked->id,
                    'auto_no_show',
                    null,
                    'Tự động chuyển No-show sau giờ phát suất (xử lý lúc '.$now->format('d/m/Y H:i:s').').',
                    ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $locked->user_id, 'serve_date' => $locked->serve_date->toDateString()],
                    ['status' => MealRegistration::STATUS_NO_SHOW, 'user_id' => $locked->user_id, 'serve_date' => $locked->serve_date->toDateString(), 'shift' => $locked->shift],
                );
            });
        }
    }

    /**
     * Sau hạn chốt ngày D lưu số suất chốt nấu (TKE05):
     * số chốt = đang chờ nhận + đã nhận + No-show + hủy sau chốt.
     */
    protected function snapshotMealCounts(Carbon $now): void
    {
        $dates = MealRegistration::query()
            ->where('shift', 'lunch')
            ->whereDate('serve_date', '<=', $now->toDateString())
            ->distinct()
            ->pluck('serve_date');

        foreach ($dates as $date) {
            $day = Carbon::parse($date)->startOfDay();
            $cutoff = $this->settings->cutoffAt($day);
            if (! $now->greaterThan($cutoff)) {
                continue;
            }

            DB::transaction(function () use ($day, $cutoff, $now): void {
                $dateString = $day->toDateString();
                $calendar = ServiceCalendar::query()->whereDate('date', $dateString)->first();
                $calendar ??= ServiceCalendar::create([
                    'date' => $dateString,
                    'is_open' => app(ServiceCalendarService::class)->defaultOpen($day),
                ]);
                $calendar = ServiceCalendar::query()->whereKey($calendar->id)->lockForUpdate()->firstOrFail();

                if ($calendar->meal_count_closed_at !== null) {
                    return;
                }

                $calendar->update([
                    'planned_meal_count' => app(MealReportService::class)->lockedCountFormula($day, $cutoff),
                    'meal_count_closed_at' => $now,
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

    /**
     * PH04: đủ N ngày làm việc kể từ lúc gửi mà vẫn Chờ xử lý thì chuyển Chờ Admin và báo một lần.
     * Tổng hạn tính từ lúc gửi, không đặt lại khi chuyển cấp; quá hạn là cờ độc lập.
     */
    protected function escalateOverdueFeedbacks(Carbon $now): void
    {
        $pending = Feedback::query()->where('status', Feedback::STATUS_PENDING)->get();
        foreach ($pending as $feedback) {
            $dueAt = $feedback->escalate_due_at ?? $this->workingDays->addWorkingDays($feedback->created_at, $this->settings->int('feedback_escalate_working_days', $feedback->created_at));
            if ($now->lessThan($dueAt)) {
                continue;
            }

            DB::transaction(function () use ($feedback, $now, $dueAt): void {
                $locked = Feedback::query()->whereKey($feedback->id)->lockForUpdate()->first();
                if (! $locked || $locked->status !== Feedback::STATUS_PENDING) {
                    return;
                }

                $reason = 'Tự động chuyển Admin do đủ thời hạn xử lý của Bếp (mốc '.$dueAt->format('H:i d/m/Y').').';
                $locked->update([
                    'status' => Feedback::STATUS_ESCALATED_ADMIN,
                    'escalated_at' => $now,
                    'escalate_due_at' => $dueAt,
                    'escalate_reason' => $reason,
                ]);
                $this->notifications->notifyRole(
                    User::ROLE_ADMIN,
                    'feedback_escalated',
                    'Phản hồi chuyển Admin xử lý',
                    'Phản hồi #'.$locked->id.' đã được tự động chuyển lên Admin.',
                    'feedback_'.$locked->id
                );
                $this->auditLog->log('feedback', $locked->id, 'auto_escalate_feedback', null, $reason,
                    ['status' => Feedback::STATUS_PENDING], ['status' => Feedback::STATUS_ESCALATED_ADMIN]);
            });
        }

        $overdue = Feedback::query()
            ->where('status', '!=', Feedback::STATUS_RESOLVED)
            ->whereNull('overdue_at')
            ->whereNotNull('sla_deadline_at')
            ->where('sla_deadline_at', '<', $now)
            ->get();
        foreach ($overdue as $feedback) {
            DB::transaction(function () use ($feedback, $now): void {
                $locked = Feedback::query()->whereKey($feedback->id)->lockForUpdate()->first();
                if (! $locked || $locked->status === Feedback::STATUS_RESOLVED || $locked->overdue_at !== null) {
                    return;
                }
                $locked->update(['overdue_at' => $now]);
                $message = 'Phản hồi #'.$locked->id.' đã quá hạn xử lý ('.$locked->sla_deadline_at->format('H:i d/m/Y').'). Vẫn có thể trả lời; cờ quá hạn được giữ lại.';
                $this->notifications->notifyRole(User::ROLE_ADMIN, 'feedback_overdue', 'Phản hồi quá hạn xử lý', $message, 'feedback_overdue_'.$locked->id);
                $this->auditLog->log('feedback', $locked->id, 'mark_feedback_overdue', null, $message);
            });
        }
    }
}
