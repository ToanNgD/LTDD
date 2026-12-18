<?php

namespace App\Services;

use App\Models\Feedback;
use App\Models\MealRegistration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phản hồi sau bữa ăn (PH01–PH06).
 * - Gửi tối đa một phản hồi cho suất đã check-in của chính mình trong 48 giờ kể từ lúc check-in (kể cả ghi đè hợp lệ).
 * - Đủ 2 ngày làm việc vẫn Chờ xử lý thì tự chuyển Chờ Admin; tổng hạn 3 ngày làm việc, quá hạn là cờ độc lập.
 * - Ngày làm việc: Thứ Hai – Thứ Bảy, nghỉ Chủ nhật.
 */
class FeedbackService
{
    public function __construct(
        protected NotificationService $notifications,
        protected AuditLogService $auditLog,
        protected SettingsService $settings,
        protected WorkingDayService $workingDays,
        protected TimeSyncService $timeSync,
    ) {}

    /** Số giờ được gửi phản hồi kể từ lúc nhận khay (mặc định 48). */
    public function windowHours(): int
    {
        return $this->settings->int('feedback_window_hours');
    }

    /**
     * Suất của nhân viên còn gửi được phản hồi: đã check-in, còn trong thời hạn, chưa có phản hồi.
     * Dùng chung cho các màn có form Gửi phản hồi (Phản hồi của tôi, Suất ăn của tôi, Lịch sử suất ăn).
     *
     * @return Collection<int, MealRegistration>
     */
    public function eligibleMeals(User $user): Collection
    {
        return MealRegistration::with('checkin')
            ->where('user_id', $user->id)
            ->where('status', MealRegistration::STATUS_CHECKED_IN)
            ->whereHas('checkin', fn ($query) => $query->where('checked_at', '>=', now()->subHours($this->windowHours())))
            ->whereDoesntHave('feedback')
            ->orderByDesc('serve_date')
            ->get();
    }

    public function feedbackDeadline(MealRegistration $meal): ?Carbon
    {
        $checkedAt = $meal->checkin?->checked_at;

        return $checkedAt?->copy()->addHours($this->settings->int('feedback_window_hours'));
    }

    public function submit(MealRegistration $meal, User $user, ?string $category, string $content, ?string $imagePath = null, ?Carbon $now = null): Feedback
    {
        $now = $now ?? now();
        if (trim($content) === '') {
            throw ValidationException::withMessages(['content' => 'Vui lòng nhập nội dung phản hồi.']);
        }

        $feedback = DB::transaction(function () use ($meal, $user, $category, $content, $imagePath, $now): Feedback {
            $lockedMeal = MealRegistration::query()->with('checkin')->whereKey($meal->id)->lockForUpdate()->firstOrFail();
            if ($lockedMeal->user_id !== $user->id || $lockedMeal->status !== MealRegistration::STATUS_CHECKED_IN || ! $lockedMeal->checkin) {
                throw ValidationException::withMessages(['meal_registration_id' => 'Chỉ có thể gửi phản hồi cho suất ăn bạn đã nhận (đã check-in).']);
            }
            $deadline = $this->feedbackDeadline($lockedMeal);
            if ($deadline && $now->greaterThan($deadline)) {
                throw ValidationException::withMessages(['meal_registration_id' => 'Đã quá 48 giờ kể từ lúc check-in ('.$lockedMeal->checkin->checked_at->format('H:i d/m/Y').'), không thể gửi phản hồi.']);
            }
            if ($lockedMeal->feedback()->exists()) {
                throw ValidationException::withMessages(['meal_registration_id' => 'Mỗi suất ăn chỉ được gửi một phản hồi.']);
            }

            $feedback = Feedback::create([
                'meal_registration_id' => $lockedMeal->id,
                'user_id' => $user->id,
                'category' => $category !== null && trim($category) !== '' ? trim($category) : null,
                'content' => $content,
                'image_path' => $imagePath,
                'status' => Feedback::STATUS_PENDING,
                'escalate_due_at' => $this->workingDays->addWorkingDays($now, $this->settings->int('feedback_escalate_working_days', $now)),
                'sla_deadline_at' => $this->workingDays->addWorkingDays($now, $this->settings->int('feedback_sla_working_days', $now)),
            ]);
            $this->auditLog->log('feedback', $feedback->id, 'submit_feedback', $user->id, 'Gửi phản hồi cho suất ngày '.$lockedMeal->serve_date->format('d/m/Y').'.',
                null, ['status' => Feedback::STATUS_PENDING, 'meal_registration_id' => $lockedMeal->id]);

            return $feedback;
        });

        $this->notifications->notifyRole(
            User::ROLE_KITCHEN,
            'feedback_new',
            'Phản hồi mới từ nhân viên',
            "Nhân viên {$user->full_name} vừa gửi phản hồi cho suất ngày {$meal->serve_date->format('d/m/Y')}.",
            'fb_'.$feedback->id
        );

        return $feedback;
    }

    /** PH02/PH03: đồng bộ trạng thái trước khi kiểm tra quyền; Bếp chỉ trả lời Chờ xử lý, Admin trả lời Chờ xử lý hoặc Chờ Admin. */
    public function reply(Feedback $feedback, User $replier, string $replyContent, ?Carbon $now = null): Feedback
    {
        $now ??= now();
        if (trim($replyContent) === '') {
            throw ValidationException::withMessages(['reply_content' => 'Vui lòng nhập nội dung trả lời.']);
        }
        $this->timeSync->syncTimeBasedStatuses($now);

        return DB::transaction(function () use ($feedback, $replier, $replyContent, $now): Feedback {
            $lockedFeedback = Feedback::query()->whereKey($feedback->id)->lockForUpdate()->firstOrFail();
            if ($lockedFeedback->status === Feedback::STATUS_RESOLVED) {
                throw ValidationException::withMessages(['reply_content' => 'Phản hồi này đã được xử lý.']);
            }
            $isAdmin = $replier->hasRole(User::ROLE_ADMIN);
            if (! $isAdmin && ! $replier->hasRole(User::ROLE_KITCHEN)) {
                abort(403, 'Bạn không có quyền trả lời phản hồi.');
            }
            if (! $isAdmin && $lockedFeedback->status !== Feedback::STATUS_PENDING) {
                throw ValidationException::withMessages(['reply_content' => 'Phản hồi đã chuyển Chờ Admin; Bếp chỉ được xem.']);
            }

            $before = $lockedFeedback->status;
            $lockedFeedback->update([
                'status' => Feedback::STATUS_RESOLVED,
                'reply_content' => $replyContent,
                'replied_by' => $replier->id,
                'replied_at' => $now,
            ]);
            $this->notifications->send(
                $lockedFeedback->user_id,
                'feedback_replied',
                'Phản hồi của bạn đã được trả lời',
                $replyContent,
                'fb_reply_'.$lockedFeedback->id
            );
            $this->auditLog->log('feedback', $lockedFeedback->id, 'reply_feedback', $replier->id,
                'Trả lời phản hồi'.($lockedFeedback->overdue_at ? ' (đã quá hạn xử lý)' : ''),
                ['status' => $before], ['status' => Feedback::STATUS_RESOLVED]);

            return $lockedFeedback->refresh();
        });
    }

    public function escalateToAdmin(Feedback $feedback, User $kitchenUser, ?string $reason = null): Feedback
    {
        abort_unless($kitchenUser->hasRole(User::ROLE_KITCHEN), 403);
        $this->timeSync->syncTimeBasedStatuses();

        return DB::transaction(function () use ($feedback, $kitchenUser, $reason): Feedback {
            $lockedFeedback = Feedback::query()->whereKey($feedback->id)->lockForUpdate()->firstOrFail();
            if ($lockedFeedback->status !== Feedback::STATUS_PENDING) {
                throw ValidationException::withMessages(['feedback' => 'Chỉ chuyển Admin phản hồi đang Chờ xử lý.']);
            }

            $lockedFeedback->update([
                'status' => Feedback::STATUS_ESCALATED_ADMIN,
                'escalated_at' => now(),
                'escalate_reason' => $reason ?? 'Bếp chuyển Admin xử lý',
            ]);
            $this->notifications->notifyRole(
                User::ROLE_ADMIN,
                'feedback_escalated',
                'Phản hồi được Bếp chuyển Admin',
                "Phản hồi #{$lockedFeedback->id} đã được Bếp chuyển lên Admin.",
                'fb_esc_'.$lockedFeedback->id
            );
            $this->auditLog->log('feedback', $lockedFeedback->id, 'escalate_feedback', $kitchenUser->id, $reason ?? 'Chuyển Admin',
                ['status' => Feedback::STATUS_PENDING], ['status' => Feedback::STATUS_ESCALATED_ADMIN]);

            return $lockedFeedback->refresh();
        });
    }

    public function all(array $filters = []): LengthAwarePaginator
    {
        $this->timeSync->syncTimeBasedStatuses();
        $query = Feedback::query()->with(['user.department', 'mealRegistration', 'replier']);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? 'all';

        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if (! empty($filters['overdue'])) {
            $query->whereNotNull('overdue_at');
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('category', 'like', '%'.$search.'%')
                    ->orWhere('content', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function ($userQuery) use ($search): void {
                        $userQuery->where('full_name', 'like', '%'.$search.'%')
                            ->orWhere('employee_code', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    });
            });
        }

        return $query->latest()->paginate(20)->withQueryString();
    }

    /** PH05: toàn bộ Phản hồi của tôi (phân trang). */
    public function mine(User $user, int $perPage = 20): LengthAwarePaginator
    {
        $this->timeSync->syncTimeBasedStatuses();

        return Feedback::query()->with(['mealRegistration', 'replier'])->where('user_id', $user->id)
            ->latest()->paginate($perPage, ['*'], 'feedback_page')->withQueryString();
    }
}
