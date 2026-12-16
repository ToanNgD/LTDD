<?php

namespace App\Services;

use App\Models\Feedback;
use App\Models\MealRegistration;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FeedbackService
{
    public function __construct(
        protected NotificationService $notifications,
        protected AuditLogService $auditLog
    ) {}

    public function submit(MealRegistration $meal, User $user, string $category, string $content, ?string $imagePath = null, ?Carbon $now = null): Feedback
    {
        $now = $now ?? now();

        if ($meal->user_id !== $user->id || $meal->status !== MealRegistration::STATUS_CHECKED_IN) {
            throw ValidationException::withMessages(['meal' => 'Chỉ có thể gửi phản hồi cho suất ăn bạn đã check-in.']);
        }

        $windowDays = (int) SystemSetting::getValue('feedback_window_days', '3');
        $checkedAt = $meal->checkin?->checked_at ?? $meal->updated_at;
        if ($now->gt(Carbon::parse($checkedAt)->addDays($windowDays))) {
            throw ValidationException::withMessages(['meal' => "Đã quá hạn {$windowDays} ngày gửi phản hồi sau check-in."]);
        }

        $slaDays = (int) SystemSetting::getValue('feedback_sla_days', '3');

        $feedback = DB::transaction(function () use ($meal, $user, $category, $content, $imagePath, $now, $slaDays): Feedback {
            $lockedMeal = MealRegistration::query()->whereKey($meal->id)->lockForUpdate()->firstOrFail();
            if ($lockedMeal->user_id !== $user->id || $lockedMeal->status !== MealRegistration::STATUS_CHECKED_IN) {
                throw ValidationException::withMessages(['meal_registration_id' => 'Chỉ có thể gửi phản hồi cho suất bạn đã nhận.']);
            }
            if ($lockedMeal->feedback()->exists()) {
                throw ValidationException::withMessages(['meal_registration_id' => 'Mỗi suất ăn chỉ được gửi một phản hồi.']);
            }

            $feedback = Feedback::create([
                'meal_registration_id' => $lockedMeal->id,
                'user_id' => $user->id,
                'category' => $category,
                'content' => $content,
                'image_path' => $imagePath,
                'status' => Feedback::STATUS_PENDING,
                'sla_deadline_at' => $now->copy()->addDays($slaDays),
            ]);
            $this->auditLog->log('feedback', $feedback->id, 'submit_feedback', $user->id, 'Gửi phản hồi sau bữa ăn.');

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

    public function reply(Feedback $feedback, User $replier, string $replyContent): Feedback
    {
        if (trim($replyContent) === '') {
            throw ValidationException::withMessages(['reply_content' => 'Vui lòng nhập nội dung trả lời.']);
        }

        return DB::transaction(function () use ($feedback, $replier, $replyContent): Feedback {
            $lockedFeedback = Feedback::query()->whereKey($feedback->id)->lockForUpdate()->firstOrFail();
            if ($replier->hasRole(User::ROLE_KITCHEN) && $lockedFeedback->status !== Feedback::STATUS_PENDING) {
                throw ValidationException::withMessages(['feedback' => 'Phản hồi đã được chuyển Admin hoặc xử lý xong.']);
            }
            if ($lockedFeedback->status === Feedback::STATUS_RESOLVED) {
                throw ValidationException::withMessages(['reply_content' => 'Phản hồi này đã được xử lý.']);
            }

            $lockedFeedback->update([
                'status' => Feedback::STATUS_RESOLVED,
                'reply_content' => $replyContent,
                'replied_by' => $replier->id,
                'replied_at' => now(),
            ]);
            $this->notifications->send(
                $lockedFeedback->user_id,
                'feedback_replied',
                'Phản hồi của bạn đã được trả lời',
                $replyContent,
                'fb_reply_'.$lockedFeedback->id
            );
            $this->auditLog->log('feedback', $lockedFeedback->id, 'reply_feedback', $replier->id, 'Trả lời phản hồi');

            return $lockedFeedback->refresh();
        });
    }

    public function escalateToAdmin(Feedback $feedback, User $kitchenUser, ?string $reason = null): Feedback
    {
        return DB::transaction(function () use ($feedback, $kitchenUser, $reason): Feedback {
            abort_unless($kitchenUser->hasRole(User::ROLE_KITCHEN), 403);
            $lockedFeedback = Feedback::query()->whereKey($feedback->id)->lockForUpdate()->firstOrFail();
            if ($lockedFeedback->status === Feedback::STATUS_RESOLVED) {
                throw ValidationException::withMessages(['feedback' => 'Phản hồi đã được xử lý, không thể chuyển tiếp.']);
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
            $this->auditLog->log('feedback', $lockedFeedback->id, 'escalate_feedback', $kitchenUser->id, $reason ?? 'Chuyển Admin');

            return $lockedFeedback->refresh();
        });
    }

    public function all(array $filters = [], bool $forKitchen = false): LengthAwarePaginator
    {
        $query = Feedback::query()->with(['user.department', 'mealRegistration']);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? 'all';

        if ($forKitchen) {
            $query->where('status', Feedback::STATUS_PENDING);
        } elseif ($status !== 'all') {
            $query->where('status', $status);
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
}
