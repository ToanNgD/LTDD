<?php

namespace App\Services;

use App\Models\MealRegistration;
use App\Models\Menu;
use App\Models\MenuChangeRequest;
use App\Models\MenuPublication;
use App\Models\User;
use App\Support\VnDate;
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

    public const MSG_OUTSIDE_WEEK = 'Ngày áp dụng không thuộc tuần được phép lập thực đơn.';

    public const MSG_CLOSED_DAY = 'Ngày được chọn không phục vụ suất ăn.';

    public const MSG_EXISTS = 'Ngày được chọn đã có thực đơn.';

    public const MSG_CREATE_CLOSED = 'Đã hết thời gian lập thực đơn cho tuần kế tiếp.';

    public const MSG_NO_DISHES = 'Vui lòng bổ sung món ăn trước khi gửi duyệt.';

    public const MSG_SUBMIT_CLOSED = 'Đã hết thời hạn gửi duyệt thực đơn cho tuần được chọn.';

    public const MSG_DAY_LOCKED = 'Ngày này đã chốt. Vui lòng chọn ngày khác để gửi duyệt.';

    public const MSG_STATUS_CHANGED = 'Trạng thái thực đơn đã thay đổi, vui lòng kiểm tra lại.';

    public const MSG_SOFT_LATE = 'Đã quá hạn gửi lần đầu. Bạn vẫn có thể gửi duyệt đến 17:00 thứ Bảy.';

    /** Tuần được phép lập thực đơn: tuần kế tiếp tính từ thời điểm hiện tại (UC-3.2 bước 2–3). */
    public function allowedWeekStart(?Carbon $now = null): Carbon
    {
        return ($now ?? now())->copy()->startOfWeek(Carbon::MONDAY)->addWeek();
    }

    /**
     * Thông tin tuần đang được phép lập, dùng cho giao diện lập thực đơn.
     *
     * @return array{start: Carbon, end: Carbon, soft_deadline: Carbon, hard_deadline: Carbon, open: bool, days: list<array{date: string, label: string, status: string, message: ?string}>}
     */
    public function creationWindow(?Carbon $now = null): array
    {
        $now = $now ?? now();
        $start = $this->allowedWeekStart($now);
        $open = ! $this->isPastHardDeadline($start, $now);
        $existing = Menu::query()->whereDate('serve_date', '>=', $start->toDateString())->whereDate('serve_date', '<=', $start->copy()->addDays(6)->toDateString())
            ->pluck('serve_date')->map(fn ($date) => Carbon::parse($date)->toDateString())->all();
        $days = [];
        foreach (CarbonPeriod::create($start, $start->copy()->addDays(6)) as $day) {
            $status = match (true) {
                ! $this->calendar->isOpen($day) => 'closed',
                in_array($day->toDateString(), $existing, true) => 'exists',
                default => 'available',
            };
            $days[] = [
                'date' => $day->toDateString(),
                'label' => VnDate::label($day, 'd/m'),
                'status' => $status,
                'message' => match ($status) {
                    'closed' => self::MSG_CLOSED_DAY,
                    'exists' => self::MSG_EXISTS,
                    default => null,
                },
            ];
        }

        return [
            'start' => $start,
            'end' => $start->copy()->addDays(6),
            'soft_deadline' => $this->submissionDeadline($start),
            'hard_deadline' => $this->approvalDeadline($start),
            'open' => $open,
            'days' => $days,
        ];
    }

    /** Chuẩn hóa danh sách món: mỗi món một dòng; chấp nhận cả dấu chấm phẩy; bỏ dòng trống và khoảng trắng thừa. */
    public function normalizeDishList(?string $dishes): string
    {
        $items = preg_split('/[\r\n;]+/u', (string) $dishes) ?: [];

        return collect($items)->map(fn (string $item): string => trim(preg_replace('/\s+/u', ' ', $item) ?? ''))
            ->filter(fn (string $item): bool => $item !== '')->implode("\n");
    }

    /** Kiểm tra một ngày để lập mới thực đơn (UC-3.2 bước 7). Trả về lý do không hợp lệ hoặc null. */
    public function newMenuDateError(?string $date, ?Carbon $now = null, ?int $ignoreMenuId = null): ?string
    {
        $now = $now ?? now();
        if ($date === null || trim($date) === '') {
            return 'Vui lòng chọn ngày áp dụng.';
        }
        try {
            $day = Carbon::createFromFormat('!Y-m-d', $date);
        } catch (\Throwable) {
            $day = null;
        }
        if (! $day || $day->format('Y-m-d') !== $date) {
            return 'Ngày áp dụng không hợp lệ.';
        }
        $weekStart = $this->allowedWeekStart($now);
        if ($day->lt($weekStart) || $day->gt($weekStart->copy()->addDays(6))) {
            return self::MSG_OUTSIDE_WEEK;
        }
        if ($this->isPastHardDeadline($day, $now)) {
            return self::MSG_CREATE_CLOSED;
        }
        if (! $this->calendar->isOpen($day)) {
            return self::MSG_CLOSED_DAY;
        }
        $exists = Menu::query()->whereDate('serve_date', $date)->where('shift', 'lunch')
            ->when($ignoreMenuId, fn ($query) => $query->whereKeyNot($ignoreMenuId))->exists();

        return $exists ? self::MSG_EXISTS : null;
    }

    public function saveDraft(User $user, array $data): Menu
    {
        return DB::transaction(function () use ($user, $data): Menu {
            $date = isset($data['menu_date']) ? (string) $data['menu_date'] : null;
            if ($message = $this->newMenuDateError($date)) {
                throw ValidationException::withMessages(['menu_date' => $message]);
            }
            $existing = Menu::query()->whereDate('serve_date', $date)->where('shift', 'lunch')->lockForUpdate()->first();
            if ($existing) {
                throw ValidationException::withMessages(['menu_date' => self::MSG_EXISTS]);
            }

            $menu = Menu::create([
                'serve_date' => $date,
                'shift' => 'lunch',
                'dishes' => $this->normalizeDishList($data['dishes'] ?? ''),
                'note' => filled($data['kitchen_notes'] ?? null) ? trim((string) $data['kitchen_notes']) : null,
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

    /**
     * UC-3.2 bước 7–9, Luồng con 4–5: lưu từng ngày hợp lệ ở Nháp, ngày không hợp lệ bị loại kèm lý do,
     * không để một ngày sai làm hỏng cả lô và không ghi đè thực đơn đã có.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{saved: Collection<int, Menu>, failed: list<array{index: int, date: ?string, message: string}>}
     */
    public function saveBatch(User $user, array $rows): array
    {
        $saved = collect();
        $failed = [];
        $seen = [];
        foreach (array_values($rows) as $index => $row) {
            $date = isset($row['menu_date']) && is_string($row['menu_date']) ? trim($row['menu_date']) : null;
            if ($date !== null && $date !== '' && in_array($date, $seen, true)) {
                $failed[] = ['index' => $index, 'date' => $date, 'message' => 'Ngày được chọn bị lặp trong danh sách.'];

                continue;
            }
            if ($date !== null && $date !== '') {
                $seen[] = $date;
            }
            try {
                $saved->push($this->saveDraft($user, ['menu_date' => $date] + $row));
            } catch (ValidationException $exception) {
                $failed[] = ['index' => $index, 'date' => $date, 'message' => (string) collect($exception->errors())->flatten()->first()];
            } catch (UniqueConstraintViolationException) {
                $failed[] = ['index' => $index, 'date' => $date, 'message' => self::MSG_EXISTS];
            }
        }

        return ['saved' => $saved, 'failed' => $failed];
    }

    /** UC-3.3 Luồng con 1: lý do thực đơn không được mở/sửa, hoặc null nếu được sửa. */
    public function editBlockReason(Menu $menu, ?Carbon $now = null): ?string
    {
        $now = $now ?? now();

        return match (true) {
            $menu->status === Menu::STATUS_PENDING => 'Thực đơn đang chờ phê duyệt, không thể chỉnh sửa.',
            $menu->status === Menu::STATUS_APPROVED => 'Thực đơn đã được phê duyệt, không thể chỉnh sửa trực tiếp.',
            $menu->status === Menu::STATUS_EXPIRED => 'Đã hết thời hạn chỉnh sửa thực đơn.',
            ! in_array($menu->status, [Menu::STATUS_DRAFT, Menu::STATUS_REJECTED], true) => self::MSG_STATUS_CHANGED,
            $menu->serve_date->lt($now->copy()->startOfDay()) => 'Đã hết thời hạn chỉnh sửa thực đơn.',
            $menu->wasEverSubmitted() && $this->isPastHardDeadline($menu->serve_date, $now) => 'Đã hết thời hạn chỉnh sửa thực đơn.',
            default => null,
        };
    }

    /** UC-3.4: lý do thực đơn chưa gửi duyệt được, hoặc null nếu đủ điều kiện. */
    public function submitBlockReason(Menu $menu, ?Carbon $now = null): ?string
    {
        $now = $now ?? now();

        return match (true) {
            ! in_array($menu->status, [Menu::STATUS_DRAFT, Menu::STATUS_REJECTED], true) => self::MSG_STATUS_CHANGED,
            $menu->serve_date->lt($now->copy()->startOfDay()) => self::MSG_SUBMIT_CLOSED,
            $this->isPastHardDeadline($menu->serve_date, $now) => $menu->wasEverSubmitted() ? self::MSG_SUBMIT_CLOSED : self::MSG_DAY_LOCKED,
            ! $this->calendar->isOpen($menu->serve_date) => self::MSG_CLOSED_DAY,
            blank($menu->dishes) => self::MSG_NO_DISHES,
            default => null,
        };
    }

    /** Gửi lần đầu sau hạn mềm 17:00 thứ Năm (cảnh báo cam, vẫn được gửi). */
    public function isFirstSubmitLate(Menu $menu, ?Carbon $now = null): bool
    {
        return ! $menu->wasEverSubmitted() && ($now ?? now())->greaterThan($this->submissionDeadline($menu->serve_date));
    }

    /**
     * TD04: bản nháp chưa từng gửi được sửa nội dung và đổi ngày áp dụng (ngày mới phải còn đủ điều kiện lập và gửi);
     * bản đã từng bị từ chối chỉ được sửa nội dung trước hạn chốt, giữ ngày và lịch sử gửi duyệt.
     * Sau hạn chốt bản nháp chưa từng gửi vẫn được lưu nhưng không được gửi duyệt ngày cũ.
     */
    public function updateDraft(string $date, User $user, array $data): Menu
    {
        return DB::transaction(function () use ($date, $user, $data): Menu {
            $menu = Menu::query()->whereDate('serve_date', $date)->where('shift', 'lunch')->lockForUpdate()->firstOrFail();
            if ($message = $this->editBlockReason($menu)) {
                throw ValidationException::withMessages(['status' => $message]);
            }
            $newDate = isset($data['menu_date']) && $data['menu_date'] !== '' ? Carbon::parse($data['menu_date'])->startOfDay() : $menu->serve_date->copy();
            $dateChanged = ! $newDate->isSameDay($menu->serve_date);

            if ($dateChanged && $menu->wasEverSubmitted()) {
                throw ValidationException::withMessages(['menu_date' => 'Thực đơn đã từng gửi duyệt phải giữ nguyên ngày áp dụng.']);
            }
            if ($dateChanged && ($message = $this->newMenuDateError($newDate->toDateString(), null, $menu->id))) {
                throw ValidationException::withMessages(['menu_date' => $message === self::MSG_CREATE_CLOSED ? 'Ngày được chọn đã quá hạn lập thực đơn.' : $message]);
            }

            $before = ['serve_date' => $menu->serve_date->toDateString(), 'dishes' => $menu->dishes, 'note' => $menu->note, 'status' => $menu->status];
            $menu->update([
                'serve_date' => $newDate->toDateString(),
                'dishes' => $this->normalizeDishList($data['dishes'] ?? ''),
                'note' => filled($data['kitchen_notes'] ?? null) ? trim((string) $data['kitchen_notes']) : null,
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
            if ($message = $this->submitBlockReason($menu)) {
                throw ValidationException::withMessages([$message === self::MSG_NO_DISHES ? 'dishes' : 'status' => $message]);
            }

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

    /**
     * UC-3.4 bước 5–9: gửi duyệt một hoặc nhiều ngày sau khi Bếp xác nhận; xử lý độc lập từng ngày.
     *
     * @param  array<int, string>  $dates
     * @return array<string, array{ok: bool, message: string}>
     */
    public function submitMany(array $dates, User $user): array
    {
        $results = [];
        foreach (collect($dates)->filter(fn ($date) => is_string($date))->unique()->sort() as $date) {
            try {
                $menu = $this->submit($date, $user);
                $results[$date] = ['ok' => true, 'message' => $menu->is_late_submit ? 'Đã gửi duyệt (gửi trễ hạn)' : 'Đã gửi duyệt'];
            } catch (ValidationException $exception) {
                $results[$date] = ['ok' => false, 'message' => (string) collect($exception->errors())->flatten()->first()];
            } catch (ModelNotFoundException) {
                $results[$date] = ['ok' => false, 'message' => 'Không tìm thấy thực đơn.'];
            }
        }

        return $results;
    }

    /**
     * @param  string|null  $seenVersion  thời điểm gửi duyệt Admin đã xem (UC-3.5 bước 8); khác lần gửi hiện tại thì không ghi nhận.
     */
    public function approve(string $date, User $user, ?string $seenVersion = null): Menu
    {
        $this->syncDeadlines();

        return DB::transaction(function () use ($date, $user, $seenVersion): Menu {
            $menu = Menu::query()->whereDate('serve_date', $date)->where('shift', 'lunch')->lockForUpdate()->firstOrFail();
            $this->assertPendingAndInTime($menu, $seenVersion, 'phê duyệt');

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
     * @param  array<string, string>  $versions  lần gửi Admin đã xem theo từng ngày
     * @return array<string, array{ok: bool, message: string}>
     */
    public function approveMany(array $dates, User $user, array $versions = []): array
    {
        $results = [];
        foreach (collect($dates)->unique()->sort() as $date) {
            try {
                $this->approve($date, $user, $versions[$date] ?? null);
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
            throw ValidationException::withMessages(['rejection_reason' => 'Vui lòng nhập lý do từ chối.']);
        }

        $this->syncDeadlines();
        $seenVersion = isset($data['version']) && is_string($data['version']) ? $data['version'] : null;

        return DB::transaction(function () use ($date, $user, $reason, $seenVersion): Menu {
            $menu = Menu::query()->whereDate('serve_date', $date)->where('shift', 'lunch')->lockForUpdate()->firstOrFail();
            $this->assertPendingAndInTime($menu, $seenVersion, 'từ chối');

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

    /** So sánh hai danh sách món theo định dạng chuẩn (mỗi món một dòng, bỏ khoảng trắng thừa, không phân biệt hoa thường). */
    public function sameDishes(?string $first, ?string $second): bool
    {
        return mb_strtolower($this->normalizeDishList($first)) === mb_strtolower($this->normalizeDishList($second));
    }

    public function requestChange(Menu $menu, User $user, array $data): MenuChangeRequest
    {
        $proposed = $this->normalizeDishList($data['proposed_dishes'] ?? '');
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
            if ($message = $this->canRequestChange($locked)) {
                throw ValidationException::withMessages(['proposed_dishes' => $message]);
            }
            if ($this->sameDishes($proposed, $locked->dishes)) {
                throw ValidationException::withMessages(['proposed_dishes' => 'Danh sách món ăn đề xuất chưa có thay đổi.']);
            }
            // Bản gốc Bếp đã xem (gửi kèm form) khác thực đơn đang áp dụng thật sự thì không ghi đè.
            // So sánh theo định dạng chuẩn để xuống dòng của trình duyệt (CRLF) không bị coi là thay đổi.
            if (array_key_exists('original_dishes', $data) && ! $this->sameDishes((string) $data['original_dishes'], $locked->dishes)) {
                throw ValidationException::withMessages(['proposed_dishes' => 'Thực đơn đã được cập nhật. Vui lòng kiểm tra lại nội dung trước khi gửi đề xuất.']);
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
            if (! $this->sameDishes($menu->dishes, $locked->original_dishes) || $menu->status !== Menu::STATUS_APPROVED) {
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
            $this->notifications->send($locked->requested_by, 'menu_change_approved', 'Đề xuất điều chỉnh đã được duyệt',
                'Thực đơn ngày '.$dateLabel." đã cập nhật theo đề xuất.\nMón cũ:\n{$oldDishes}\nMón mới:\n{$menu->dishes}", 'menu_change_result_'.$locked->id);
            $userIds = MealRegistration::query()->whereDate('serve_date', $menu->serve_date->toDateString())
                ->where('status', MealRegistration::STATUS_REGISTERED)->pluck('user_id')->unique();
            foreach ($userIds as $userId) {
                $this->notifications->send($userId, 'menu_changed', 'Thực đơn ngày '.$dateLabel.' đã thay đổi',
                    "Ngày áp dụng: {$dateLabel}\nMón cũ:\n{$oldDishes}\nMón mới:\n{$menu->dishes}\nSuất ăn và mã QR của bạn giữ nguyên.", 'menu_changed_'.$locked->id);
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

    private function assertBeforeHardDeadline(Carbon $serveDate, string $field, string $message): void
    {
        if ($this->isPastHardDeadline($serveDate)) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /** Phiên bản lần gửi duyệt dùng để phát hiện thực đơn đã đổi kể từ lúc Admin mở xem. */
    public function submissionVersion(Menu $menu): string
    {
        return (string) ($menu->submitted_at?->format('Y-m-d H:i:s') ?? '');
    }

    private function assertPendingAndInTime(Menu $menu, ?string $seenVersion = null, string $action = 'phê duyệt'): void
    {
        $pastDeadline = $menu->status === Menu::STATUS_EXPIRED || $this->isPastHardDeadline($menu->serve_date);
        if (! $pastDeadline && ($menu->status !== Menu::STATUS_PENDING || ($seenVersion !== null && $seenVersion !== $this->submissionVersion($menu)))) {
            throw ValidationException::withMessages(['status' => 'Thông tin thực đơn đã thay đổi. Vui lòng kiểm tra lại trước khi '.$action.'.']);
        }
        if ($pastDeadline) {
            throw ValidationException::withMessages(['status' => $action === 'từ chối'
                ? 'Đã hết thời hạn phê duyệt thực đơn, không thể thực hiện từ chối.'
                : 'Đã hết thời hạn phê duyệt thực đơn cho tuần được chọn.']);
        }
    }
}
