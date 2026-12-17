<?php

namespace App\Services;

use App\Models\MealRegistration;
use App\Models\Menu;
use App\Models\MenuChangeRequest;
use App\Models\MenuPublication;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lập, gửi, duyệt, dự phòng và điều chỉnh thực đơn (TD01–TD10, UC-3.x).
 * Hạn tuần: gửi trước 17:00 thứ Năm (sau đó gắn cờ trễ), hạn chốt cứng 17:00 thứ Bảy của tuần trước tuần áp dụng.
 */
class MenuService
{
    public function __construct(
        protected NotificationService $notifications,
        protected AuditLogService $auditLog,
        protected ServiceCalendarService $calendar,
        protected WorkingDayService $workingDays,
    ) {}

    public function saveDraft(User $user, array $data): Menu
    {
        return DB::transaction(function () use ($user, $data): Menu {
            $this->assertServiceDate($data['menu_date']);
            $this->assertBeforeHardDeadline(Carbon::parse($data['menu_date']), 'menu_date', 'Đã qua hạn chốt 17:00 thứ Bảy, không thể lập mới thực đơn cho ngày này.');
            $existing = Menu::query()->whereDate('serve_date', $data['menu_date'])->where('shift', 'lunch')->lockForUpdate()->first();
            if ($existing) {
                throw ValidationException::withMessages(['menu_date' => 'Ngày này đã có thực đơn. Hãy mở thực đơn hiện có để chỉnh sửa.']);
            }

            $menu = Menu::create([
                'serve_date' => $data['menu_date'],
                'shift' => 'lunch',
                'dishes' => $data['dishes'] ?? '',
                'note' => $data['kitchen_notes'] ?? null,
                'estimated_cost' => $data['estimated_cost'] ?? null,
                'status' => Menu::STATUS_DRAFT,
                'reject_reason' => null,
                'submitted_by' => $user->id,
            ]);

            $this->auditLog->log('menu', $menu->id, 'create_menu_draft', $user->id, 'Tạo thực đơn nháp cho ngày '.$menu->serve_date->toDateString(),
                null, ['serve_date' => $menu->serve_date->toDateString(), 'dishes' => $menu->dishes, 'status' => Menu::STATUS_DRAFT]);

            return $menu;
        });
    }

    public function assertServiceDate(string $date): void
    {
        $this->calendar->assertOpen($date, 'menu_date');
    }

    public function saveBatch(User $user, array $rows, bool $submitNow = false): Collection
    {
        try {
            return DB::transaction(function () use ($user, $rows, $submitNow): Collection {
                $menus = collect();
                foreach ($rows as $index => $row) {
                    try {
                        $menu = $this->saveDraft($user, $row);
                        $menus->push($submitNow ? $this->submit($row['menu_date'], $user) : $menu);
                    } catch (ValidationException $exception) {
                        throw ValidationException::withMessages(['menus.'.$index.'.menu_date' => 'Dòng '.($index + 1).': '.collect($exception->errors())->flatten()->first()]);
                    }
                }

                return $menus;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['menus' => 'Một ngày vừa được tạo thực đơn ở phiên khác. Hãy tải lại và kiểm tra danh sách.']);
        }
    }

    /**
     * TD04: bản nháp chưa từng gửi được sửa nội dung và đổi ngày áp dụng (ngày mới phải còn đủ điều kiện lập và gửi);
     * bản đã từng bị từ chối chỉ được sửa nội dung trước hạn chốt, giữ ngày và lịch sử gửi duyệt.
     * Sau hạn chốt bản nháp vẫn được lưu với ngày cũ nhưng không được gửi duyệt.
     */
    public function updateDraft(string $date, User $user, array $data): Menu
    {
        return DB::transaction(function () use ($date, $user, $data): Menu {
            $menu = Menu::query()->whereDate('serve_date', $date)->where('shift', 'lunch')->lockForUpdate()->firstOrFail();
            if (! in_array($menu->status, [Menu::STATUS_DRAFT, Menu::STATUS_REJECTED], true)) {
                throw ValidationException::withMessages(['status' => 'Chỉ có thể chỉnh sửa thực đơn Nháp hoặc Không duyệt.']);
            }
            $neverSubmitted = $menu->first_submitted_at === null && $menu->submitted_at === null;
            $newDate = isset($data['menu_date']) && $data['menu_date'] !== '' ? Carbon::parse($data['menu_date'])->startOfDay() : $menu->serve_date->copy();
            $dateChanged = ! $newDate->isSameDay($menu->serve_date);

            if (! $neverSubmitted) {
                if ($dateChanged) {
                    throw ValidationException::withMessages(['menu_date' => 'Thực đơn đã từng gửi duyệt phải giữ nguyên ngày áp dụng.']);
                }
                $this->assertBeforeHardDeadline($menu->serve_date, 'status', 'Thực đơn đã từng bị từ chối chỉ được chỉnh sửa trước hạn chốt 17:00 thứ Bảy.');
            }
            if ($dateChanged) {
                $this->assertServiceDate($newDate->toDateString());
                if ($newDate->lt(today())) {
                    throw ValidationException::withMessages(['menu_date' => 'Không thể chuyển thực đơn sang ngày đã qua.']);
                }
                $this->assertBeforeHardDeadline($newDate, 'menu_date', 'Ngày áp dụng mới đã qua hạn chốt, không còn đủ điều kiện lập và gửi duyệt.');
                if (Menu::query()->whereDate('serve_date', $newDate->toDateString())->where('shift', 'lunch')->whereKeyNot($menu->id)->exists()) {
                    throw ValidationException::withMessages(['menu_date' => 'Ngày áp dụng mới đã có thực đơn.']);
                }
            }

            $before = ['serve_date' => $menu->serve_date->toDateString(), 'dishes' => $menu->dishes, 'note' => $menu->note, 'status' => $menu->status];
            $menu->update([
                'serve_date' => $newDate->toDateString(),
                'dishes' => $data['dishes'] ?? '',
                'note' => $data['kitchen_notes'] ?? null,
                'estimated_cost' => $data['estimated_cost'] ?? null,
                'status' => Menu::STATUS_DRAFT,
                'approval_deadline' => null,
                'approved_by' => null,
                'approved_at' => null,
            ]);
            $this->auditLog->log('menu', $menu->id, $dateChanged ? 'change_menu_date' : 'edit_menu_draft', $user->id,
                $dateChanged ? 'Đổi ngày áp dụng thực đơn nháp.' : 'Cập nhật thực đơn nháp.',
                $before, ['serve_date' => $newDate->toDateString(), 'dishes' => $menu->dishes, 'note' => $menu->note, 'status' => Menu::STATUS_DRAFT]);

            return $menu->refresh();
        });
    }

    public function submit(string $date, User $user): Menu
    {
        return DB::transaction(function () use ($date, $user): Menu {
            $menu = Menu::query()->whereDate('serve_date', $date)->where('shift', 'lunch')->lockForUpdate()->firstOrFail();
            if (! in_array($menu->status, [Menu::STATUS_DRAFT, Menu::STATUS_REJECTED], true)) {
                throw ValidationException::withMessages(['status' => 'Chỉ có thể gửi duyệt thực đơn Nháp hoặc Không duyệt.']);
            }
            if (blank($menu->dishes)) {
                throw ValidationException::withMessages(['dishes' => 'Phải bổ sung danh sách món ăn trước khi gửi duyệt.']);
            }
            if ($menu->serve_date->isBefore(today())) {
                throw ValidationException::withMessages(['status' => 'Không thể gửi duyệt thực đơn của ngày đã qua.']);
            }
            $this->assertServiceDate($menu->serve_date->toDateString());
            $this->assertBeforeHardDeadline($menu->serve_date, 'status', 'Đã qua hạn chốt 17:00 thứ Bảy ('.$this->approvalDeadline($menu->serve_date)->format('d/m/Y').'), không thể gửi duyệt.');

            $firstSubmittedAt = $menu->first_submitted_at ?? $menu->submitted_at ?? now();
            $menu->update([
                'status' => Menu::STATUS_PENDING,
                'submitted_by' => $user->id,
                'first_submitted_at' => $firstSubmittedAt,
                'submitted_at' => now(),
                'approval_deadline' => $this->approvalDeadline($menu->serve_date),
                'is_late_submit' => $firstSubmittedAt->gt($this->submissionDeadline($menu->serve_date)),
                'reject_reason' => null,
            ]);

            $submissionLog = $this->auditLog->log('menu', $menu->id, 'submit_menu', $user->id, 'Gửi duyệt thực đơn ngày '.$menu->serve_date->toDateString().($menu->is_late_submit ? ' (gửi trễ sau 17:00 thứ Năm)' : ''),
                ['status' => Menu::STATUS_DRAFT], ['status' => Menu::STATUS_PENDING, 'is_late_submit' => $menu->is_late_submit]);
            $this->notifications->notifyRole(
                User::ROLE_ADMIN,
                'menu_submitted',
                'Thực đơn chờ duyệt',
                'Bếp đã gửi thực đơn ngày '.$menu->serve_date->format('d/m/Y').' để duyệt'.($menu->is_late_submit ? ' (gửi trễ).' : '.'),
                'menu_'.$menu->id.'_submission_'.$submissionLog->id
            );

            return $menu->refresh();
        });
    }

    public function approve(string $date, User $user): Menu
    {
        $this->syncDeadlines();

        return DB::transaction(function () use ($date, $user): Menu {
            $menu = Menu::query()->whereDate('serve_date', $date)->where('shift', 'lunch')->lockForUpdate()->firstOrFail();
            $this->assertPendingAndInTime($menu);

            $menu->update([
                'status' => Menu::STATUS_APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
                'is_late_approve' => false,
            ]);
            $this->publish($menu, now());

            if ($menu->submitted_by) {
                $this->notifications->send($menu->submitted_by, 'menu_approved', 'Thực đơn đã được duyệt', 'Thực đơn ngày '.$menu->serve_date->format('d/m/Y').' đã được duyệt và công bố.', 'menu_approved_'.$menu->id);
            }

            $this->auditLog->log('menu', $menu->id, 'approve_menu', $user->id, 'Phê duyệt và công bố thực đơn.', ['status' => Menu::STATUS_PENDING], ['status' => Menu::STATUS_APPROVED]);

            return $menu->refresh();
        });
    }

    /**
     * TD03: duyệt một hoặc nhiều ngày; xử lý từng bản hợp lệ và trả kết quả từng ngày.
     *
     * @param  array<int, string>  $dates
     * @return array<string, array{ok: bool, message: string}>
     */
    public function approveMany(array $dates, User $user): array
    {
        $results = [];
        foreach (collect($dates)->unique()->sort() as $date) {
            try {
                $this->approve($date, $user);
                $results[$date] = ['ok' => true, 'message' => 'Đã duyệt'];
            } catch (ValidationException $exception) {
                $results[$date] = ['ok' => false, 'message' => collect($exception->errors())->flatten()->first()];
            } catch (ModelNotFoundException) {
                $results[$date] = ['ok' => false, 'message' => 'Không tìm thấy thực đơn.'];
            }
        }

        return $results;
    }

    public function reject(string $date, User $user, array $data): Menu
    {
        $reason = trim((string) ($data['rejection_reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'Vui lòng nhập lý do không duyệt.']);
        }

        $this->syncDeadlines();

        return DB::transaction(function () use ($date, $user, $reason): Menu {
            $menu = Menu::query()->whereDate('serve_date', $date)->where('shift', 'lunch')->lockForUpdate()->firstOrFail();
            $this->assertPendingAndInTime($menu);

            $menu->update([
                'status' => Menu::STATUS_REJECTED,
                'reject_reason' => $reason,
                'approved_by' => null,
                'approved_at' => null,
            ]);

            if ($menu->submitted_by) {
                $this->notifications->send($menu->submitted_by, 'menu_rejected', 'Thực đơn cần chỉnh sửa', 'Thực đơn ngày '.$menu->serve_date->format('d/m/Y').' chưa được duyệt: '.$reason, 'menu_rejected_'.$menu->id.'_'.now()->timestamp);
            }

            $this->auditLog->log('menu', $menu->id, 'reject_menu', $user->id, "Không duyệt thực đơn: {$reason}", ['status' => Menu::STATUS_PENDING], ['status' => Menu::STATUS_REJECTED, 'reason' => $reason]);

            return $menu->refresh();
        });
    }

    /** Hạn gửi mềm: 17:00 thứ Năm tuần trước tuần áp dụng. */
    public function submissionDeadline(Carbon $serveDate): Carbon
    {
        return $serveDate->copy()->startOfWeek(Carbon::MONDAY)->subDays(4)->setTime(17, 0);
    }

    /** Hạn chốt cứng: 17:00 thứ Bảy tuần trước tuần áp dụng; sau mốc này khóa lập mới, gửi và duyệt lần đầu. */
    public function approvalDeadline(Carbon $serveDate): Carbon
    {
        return $serveDate->copy()->startOfWeek(Carbon::MONDAY)->subDays(2)->setTime(17, 0);
    }

    public function isPastHardDeadline(Carbon $serveDate, ?Carbon $now = null): bool
    {
        return ($now ?? now())->greaterThan($this->approvalDeadline($serveDate));
    }

    /** Giữ tên cũ để lệnh qlba:expire-menu-approvals tiếp tục hoạt động. */
    public function syncApprovalDeadlines(?string $date = null): int
    {
        return $this->syncDeadlines();
    }

    /**
     * TD05, TD09: sau hạn chốt chuyển Chờ duyệt → Hết hạn duyệt; với từng ngày phục vụ đã chốt mà chưa có bản chính thức,
     * áp dụng bản đã duyệt cùng thứ tuần trước (hoặc tuần gần nhất), lưu nguồn và báo một lần; nhắc hạn trước 24 giờ.
     */
    public function syncDeadlines(?Carbon $now = null): int
    {
        $now = $now ?? now();
        $changed = 0;

        $expired = Menu::query()->where('status', Menu::STATUS_PENDING)->get()
            ->filter(fn (Menu $menu): bool => $this->isPastHardDeadline($menu->serve_date, $now));
        foreach ($expired as $menu) {
            $changed += (int) DB::transaction(function () use ($menu, $now): bool {
                $locked = Menu::query()->whereKey($menu->id)->lockForUpdate()->first();
                if (! $locked || $locked->status !== Menu::STATUS_PENDING || ! $this->isPastHardDeadline($locked->serve_date, $now)) {
                    return false;
                }
                $locked->update(['status' => Menu::STATUS_EXPIRED, 'approval_deadline' => $this->approvalDeadline($locked->serve_date)]);
                $this->auditLog->log('menu', $locked->id, 'expire_menu_approval', null, 'Quá hạn chốt 17:00 thứ Bảy, chuyển Hết hạn duyệt.', ['status' => Menu::STATUS_PENDING], ['status' => Menu::STATUS_EXPIRED]);
                if ($locked->submitted_by) {
                    $this->notifications->send($locked->submitted_by, 'menu_expired', 'Thực đơn hết hạn duyệt', 'Thực đơn ngày '.$locked->serve_date->format('d/m/Y').' chưa được duyệt trước hạn chốt và đã chuyển Hết hạn duyệt.', 'menu_expired_'.$locked->id);
                }

                return true;
            });
        }

        $weekStart = $now->copy()->startOfWeek(Carbon::MONDAY);
        foreach ([$weekStart, $weekStart->copy()->addWeek()] as $week) {
            if (! $this->isPastHardDeadline($week, $now)) {
                continue;
            }
            foreach (CarbonPeriod::create($week, $week->copy()->addDays(6)) as $day) {
                if ($day->lt($now->copy()->startOfDay()) || ! $this->calendar->isOpen($day)) {
                    continue;
                }
                $changed += (int) $this->ensurePublication($day->copy(), $now);
            }
        }

        $changed += $this->expireChangeRequests($now);
        $this->sendDeadlineReminders($now);

        return $changed;
    }

    protected function ensurePublication(Carbon $day, Carbon $now): bool
    {
        if (MenuPublication::query()->whereDate('serve_date', $day->toDateString())->where('shift', 'lunch')->exists()) {
            return false;
        }
        $approved = Menu::query()->whereDate('serve_date', $day->toDateString())->where('shift', 'lunch')->where('status', Menu::STATUS_APPROVED)->first();
        $source = $approved;
        $sourceType = 'approved';
        if (! $source) {
            for ($weeksBack = 1; $weeksBack <= 8 && ! $source; $weeksBack++) {
                $source = Menu::query()->whereDate('serve_date', $day->copy()->subWeeks($weeksBack)->toDateString())
                    ->where('shift', 'lunch')->where('status', Menu::STATUS_APPROVED)->first();
            }
            $sourceType = 'fallback';
        }
        $dayLabel = $day->format('d/m/Y');
        if (! $source) {
            $message = 'Ngày '.$dayLabel.' chưa có thực đơn chính thức và không tìm thấy bản dự phòng; nhân viên sẽ thấy "Chưa có thực đơn".';
            $this->notifications->notifyRole(User::ROLE_KITCHEN, 'menu_missing', 'Ngày phục vụ chưa có thực đơn', $message, 'menu_missing_'.$day->toDateString());
            $this->notifications->notifyRole(User::ROLE_ADMIN, 'menu_missing', 'Ngày phục vụ chưa có thực đơn', $message, 'menu_missing_'.$day->toDateString());

            return false;
        }

        try {
            MenuPublication::query()->create([
                'serve_date' => $day->toDateString(),
                'shift' => 'lunch',
                'source_menu_id' => $source->id,
                'source_type' => $sourceType,
                'dishes_snapshot' => $source->dishes,
                'published_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
        if ($sourceType === 'fallback') {
            $message = 'Ngày '.$dayLabel.' áp dụng thực đơn dự phòng lấy từ thực đơn đã duyệt ngày '.$source->serve_date->format('d/m/Y').'.';
            $this->auditLog->log('menu_publication', $source->id, 'apply_fallback_menu', null, $message, null, ['serve_date' => $day->toDateString(), 'source_date' => $source->serve_date->toDateString()]);
            $this->notifications->notifyRole(User::ROLE_KITCHEN, 'menu_fallback', 'Áp dụng thực đơn dự phòng', $message, 'menu_fallback_'.$day->toDateString());
            $this->notifications->notifyRole(User::ROLE_ADMIN, 'menu_fallback', 'Áp dụng thực đơn dự phòng', $message, 'menu_fallback_'.$day->toDateString());
        }

        return true;
    }

    protected function sendDeadlineReminders(Carbon $now): void
    {
        $nextWeek = $now->copy()->startOfWeek(Carbon::MONDAY)->addWeek();
        $soft = $this->submissionDeadline($nextWeek);
        $hard = $this->approvalDeadline($nextWeek);
        $weekKey = $nextWeek->format('Ymd');
        $missing = collect(CarbonPeriod::create($nextWeek, $nextWeek->copy()->addDays(6)))
            ->filter(fn (Carbon $day): bool => $this->calendar->isOpen($day))
            ->reject(fn (Carbon $day): bool => Menu::query()->whereDate('serve_date', $day->toDateString())
                ->whereIn('status', [Menu::STATUS_PENDING, Menu::STATUS_APPROVED])->exists())
            ->map(fn (Carbon $day): string => $day->format('d/m'))->values();

        if ($missing->isNotEmpty() && $now->gte($soft->copy()->subDay()) && $now->lt($soft)) {
            $this->notifications->notifyRole(User::ROLE_KITCHEN, 'menu_deadline_reminder', 'Nhắc hạn gửi thực đơn tuần sau',
                'Còn 24 giờ đến hạn gửi 17:00 thứ Năm. Các ngày chưa gửi duyệt: '.$missing->implode(', ').'.', 'menu_soft_reminder_'.$weekKey);
        }
        if ($missing->isNotEmpty() && $now->gte($soft) && $now->lt($hard)) {
            $this->notifications->notifyRole(User::ROLE_KITCHEN, 'menu_late_warning', 'Thực đơn tuần sau đã trễ hạn gửi',
                'Đã qua 17:00 thứ Năm. Bản gửi từ bây giờ được đánh dấu trễ; hạn chốt 17:00 thứ Bảy. Các ngày chưa gửi: '.$missing->implode(', ').'.', 'menu_late_warning_'.$weekKey);
        }
        if ($now->gte($hard->copy()->subDay()) && $now->lt($hard)) {
            if ($missing->isNotEmpty()) {
                $this->notifications->notifyRole(User::ROLE_KITCHEN, 'menu_deadline_reminder', 'Nhắc hạn chốt thực đơn',
                    'Còn 24 giờ đến hạn chốt 17:00 thứ Bảy. Các ngày chưa gửi: '.$missing->implode(', ').'.', 'menu_hard_reminder_'.$weekKey);
            }
            $pending = Menu::query()->where('status', Menu::STATUS_PENDING)
                ->whereDate('serve_date', '>=', $nextWeek->toDateString())->whereDate('serve_date', '<=', $nextWeek->copy()->addDays(6)->toDateString())->count();
            if ($pending > 0) {
                $this->notifications->notifyRole(User::ROLE_ADMIN, 'menu_deadline_reminder', 'Nhắc hạn duyệt thực đơn',
                    "Còn {$pending} thực đơn tuần sau chờ duyệt; hạn chốt 17:00 thứ Bảy.", 'menu_hard_reminder_admin_'.$weekKey);
            }
        }
    }

    /** Hạn gửi đề xuất điều chỉnh: 17:00 ngày làm việc thứ hai trước ngày áp dụng. */
    public function changeRequestSubmitDeadline(Carbon $serveDate): Carbon
    {
        return $this->workingDays->subWorkingDays($serveDate, 2)->setTime(17, 0);
    }

    /** Hạn xử lý đề xuất: 17:00 ngày làm việc liền trước ngày áp dụng. */
    public function changeRequestReviewDeadline(Carbon $serveDate): Carbon
    {
        return $this->workingDays->subWorkingDays($serveDate, 1)->setTime(17, 0);
    }

    public function canRequestChange(Menu $menu, ?Carbon $now = null): ?string
    {
        $now = $now ?? now();
        $publication = MenuPublication::query()->whereDate('serve_date', $menu->serve_date->toDateString())->where('shift', 'lunch')->first();
        if ($menu->status !== Menu::STATUS_APPROVED) {
            return 'Chỉ được phép đề xuất điều chỉnh thực đơn đã được phê duyệt.';
        }
        if ($publication && $publication->source_type === 'fallback') {
            return 'Không thể đề xuất điều chỉnh thực đơn dự phòng.';
        }
        if ($now->greaterThan($this->changeRequestSubmitDeadline($menu->serve_date))) {
            return 'Đã hết thời hạn gửi đề xuất điều chỉnh thực đơn (hạn '.$this->changeRequestSubmitDeadline($menu->serve_date)->format('H:i d/m/Y').').';
        }
        if ($menu->changeRequests()->where('status', MenuChangeRequest::STATUS_PENDING)->exists()) {
            return 'Thực đơn đã có đề xuất điều chỉnh đang chờ phê duyệt.';
        }

        return null;
    }

    public function requestChange(Menu $menu, User $user, array $data): MenuChangeRequest
    {
        $proposed = trim((string) ($data['proposed_dishes'] ?? ''));
        $reason = trim((string) ($data['reason'] ?? ''));
        $errors = [];
        if ($proposed === '') {
            $errors['proposed_dishes'] = 'Vui lòng nhập danh sách món ăn đề xuất.';
        }
        if ($reason === '') {
            $errors['reason'] = 'Vui lòng nhập lý do điều chỉnh.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($menu, $user, $data, $proposed, $reason): MenuChangeRequest {
            $locked = Menu::query()->whereKey($menu->id)->lockForUpdate()->firstOrFail();
            if (array_key_exists('original_dishes', $data) && trim((string) $data['original_dishes']) !== trim((string) $locked->dishes)) {
                throw ValidationException::withMessages(['proposed_dishes' => 'Thực đơn đã được cập nhật. Vui lòng kiểm tra lại nội dung trước khi gửi đề xuất.']);
            }
            if ($message = $this->canRequestChange($locked)) {
                throw ValidationException::withMessages(['proposed_dishes' => $message]);
            }
            if ($this->normalizeDishes($proposed) === $this->normalizeDishes((string) $locked->dishes)) {
                throw ValidationException::withMessages(['proposed_dishes' => 'Danh sách món ăn đề xuất chưa có thay đổi.']);
            }

            $request = MenuChangeRequest::query()->create([
                'menu_id' => $locked->id,
                'requested_by' => $user->id,
                'original_dishes' => $locked->dishes,
                'proposed_dishes' => $proposed,
                'proposed_note' => $data['proposed_note'] ?? null,
                'reason' => $reason,
                'status' => MenuChangeRequest::STATUS_PENDING,
                'submit_deadline_at' => $this->changeRequestSubmitDeadline($locked->serve_date),
                'expires_at' => $this->changeRequestReviewDeadline($locked->serve_date),
            ]);
            $this->auditLog->log('menu_change_request', $request->id, 'submit_menu_change', $user->id, 'Đề xuất điều chỉnh thực đơn ngày '.$locked->serve_date->format('d/m/Y').': '.$reason,
                ['dishes' => $locked->dishes], ['proposed_dishes' => $proposed]);
            $this->notifications->notifyRole(User::ROLE_ADMIN, 'menu_change_requested', 'Đề xuất điều chỉnh thực đơn',
                'Bếp đề xuất điều chỉnh thực đơn ngày '.$locked->serve_date->format('d/m/Y').'. Hạn xử lý '.$request->expires_at->format('H:i d/m/Y').'.', 'menu_change_'.$request->id);

            return $request;
        });
    }

    public function reviewChange(MenuChangeRequest $changeRequest, User $admin, bool $approve, ?string $reviewNote = null): MenuChangeRequest
    {
        $now = now();
        $reviewNote = $reviewNote !== null ? trim($reviewNote) : null;

        return DB::transaction(function () use ($changeRequest, $admin, $approve, $reviewNote, $now): MenuChangeRequest {
            $locked = MenuChangeRequest::query()->whereKey($changeRequest->id)->lockForUpdate()->firstOrFail();
            $menu = Menu::query()->whereKey($locked->menu_id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== MenuChangeRequest::STATUS_PENDING) {
                throw ValidationException::withMessages(['change_request' => 'Đề xuất đã được xử lý ('.(MenuChangeRequest::STATUS_LABELS[$locked->status] ?? $locked->status).').']);
            }
            if ($locked->expires_at && $now->greaterThan($locked->expires_at)) {
                $this->closeChangeRequest($locked, MenuChangeRequest::STATUS_EXPIRED, 'Hết thời hạn xử lý đề xuất.', null, $now);

                return $locked->refresh();
            }
            if (trim((string) $menu->dishes) !== trim((string) $locked->original_dishes) || $menu->status !== Menu::STATUS_APPROVED) {
                $this->closeChangeRequest($locked, MenuChangeRequest::STATUS_REJECTED, 'Thực đơn đang áp dụng đã thay đổi. Đề xuất điều chỉnh không còn phù hợp.', null, $now);

                return $locked->refresh();
            }

            if (! $approve) {
                if ($reviewNote === null || $reviewNote === '') {
                    throw ValidationException::withMessages(['review_note' => 'Vui lòng nhập lý do từ chối.']);
                }
                $this->closeChangeRequest($locked, MenuChangeRequest::STATUS_REJECTED, $reviewNote, $admin, $now);

                return $locked->refresh();
            }

            $oldDishes = (string) $menu->dishes;
            $menu->update(['dishes' => $locked->proposed_dishes, 'note' => $locked->proposed_note ?? $menu->note]);
            $this->publish($menu, $now);
            $locked->update(['status' => MenuChangeRequest::STATUS_APPROVED, 'reviewed_by' => $admin->id, 'reviewed_at' => $now, 'review_note' => $reviewNote]);
            $this->auditLog->log('menu', $menu->id, 'approve_menu_change', $admin->id, 'Duyệt đề xuất điều chỉnh #'.$locked->id,
                ['dishes' => $oldDishes], ['dishes' => $menu->dishes]);

            $dateLabel = $menu->serve_date->format('d/m/Y');
            $this->notifications->send($locked->requested_by, 'menu_change_approved', 'Đề xuất điều chỉnh đã được duyệt', 'Thực đơn ngày '.$dateLabel.' đã cập nhật theo đề xuất.', 'menu_change_result_'.$locked->id);
            $userIds = MealRegistration::query()->whereDate('serve_date', $menu->serve_date->toDateString())
                ->where('status', MealRegistration::STATUS_REGISTERED)->pluck('user_id')->unique();
            foreach ($userIds as $userId) {
                $this->notifications->send($userId, 'menu_changed', 'Thực đơn ngày '.$dateLabel.' đã thay đổi',
                    "Món cũ: {$oldDishes}\nMón mới: {$menu->dishes}\nSuất ăn và mã QR của bạn giữ nguyên.", 'menu_changed_'.$locked->id);
            }

            return $locked->refresh();
        });
    }

    protected function expireChangeRequests(Carbon $now): int
    {
        $count = 0;
        $expired = MenuChangeRequest::query()->where('status', MenuChangeRequest::STATUS_PENDING)->whereNotNull('expires_at')->where('expires_at', '<', $now)->get();
        foreach ($expired as $request) {
            DB::transaction(function () use ($request, $now, &$count): void {
                $locked = MenuChangeRequest::query()->whereKey($request->id)->lockForUpdate()->first();
                if ($locked && $locked->status === MenuChangeRequest::STATUS_PENDING) {
                    $this->closeChangeRequest($locked, MenuChangeRequest::STATUS_EXPIRED, 'Hết thời hạn xử lý đề xuất.', null, $now);
                    $count++;
                }
            });
        }

        return $count;
    }

    protected function closeChangeRequest(MenuChangeRequest $request, string $status, string $note, ?User $actor, Carbon $now): void
    {
        $request->update(['status' => $status, 'review_note' => $note, 'reviewed_by' => $actor?->id, 'reviewed_at' => $now]);
        $this->auditLog->log('menu_change_request', $request->id, $status === MenuChangeRequest::STATUS_EXPIRED ? 'expire_menu_change' : 'reject_menu_change', $actor?->id, $note,
            ['status' => MenuChangeRequest::STATUS_PENDING], ['status' => $status]);
        $title = $status === MenuChangeRequest::STATUS_EXPIRED ? 'Đề xuất điều chỉnh đã hết hạn' : 'Đề xuất điều chỉnh không được duyệt';
        $this->notifications->send($request->requested_by, 'menu_change_'.$status, $title, $note.' Thực đơn đã duyệt được giữ nguyên.', 'menu_change_result_'.$request->id);
    }

    /** Công bố bản đã duyệt cho ngày phục vụ (một bản công bố/ngày/ca). */
    protected function publish(Menu $menu, Carbon $now): void
    {
        $publication = MenuPublication::query()->whereDate('serve_date', $menu->serve_date->toDateString())->where('shift', 'lunch')->lockForUpdate()->first();
        $attributes = ['source_menu_id' => $menu->id, 'source_type' => 'approved', 'dishes_snapshot' => $menu->dishes, 'published_at' => $now];
        if ($publication) {
            $publication->update($attributes);
        } else {
            MenuPublication::query()->create(['serve_date' => $menu->serve_date->toDateString(), 'shift' => 'lunch'] + $attributes);
        }
    }

    private function normalizeDishes(string $dishes): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($dishes)) ?? '');
    }

    private function assertBeforeHardDeadline(Carbon $serveDate, string $field, string $message): void
    {
        if ($this->isPastHardDeadline($serveDate)) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    private function assertPendingAndInTime(Menu $menu): void
    {
        if ($menu->status !== Menu::STATUS_PENDING) {
            throw ValidationException::withMessages(['status' => 'Thực đơn ngày '.$menu->serve_date->format('d/m/Y').' không ở trạng thái Chờ duyệt.']);
        }
        if ($this->isPastHardDeadline($menu->serve_date)) {
            throw ValidationException::withMessages(['status' => 'Đã qua hạn chốt 17:00 thứ Bảy, không thể duyệt hoặc từ chối thực đơn ngày '.$menu->serve_date->format('d/m/Y').'.']);
        }
    }
}
