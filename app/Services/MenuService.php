<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\MenuPublication;
use App\Models\ServiceCalendar;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MenuService
{
    public function __construct(
        protected NotificationService $notifications,
        protected AuditLogService $auditLog
    ) {}

    public function saveDraft(User $user, array $data): Menu
    {
        return DB::transaction(function () use ($user, $data): Menu {
            $this->assertServiceDate($data['menu_date']);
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

            $this->auditLog->log('menu', $menu->id, 'create_menu_draft', $user->id, 'Tạo thực đơn nháp cho ngày '.$menu->serve_date->toDateString());

            return $menu;
        });
    }

    public function assertServiceDate(string $date): void
    {
        if (ServiceCalendar::query()->whereDate('date', $date)->where('is_open', false)->exists()) {
            throw ValidationException::withMessages(['menu_date' => 'Ngày '.$date.' không phục vụ suất ăn.']);
        }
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

    public function updateDraft(string $date, User $user, array $data): Menu
    {
        return DB::transaction(function () use ($date, $user, $data): Menu {
            $menu = Menu::query()->whereDate('serve_date', $date)->where('shift', 'lunch')->lockForUpdate()->firstOrFail();
            if (! in_array($menu->status, [Menu::STATUS_DRAFT, Menu::STATUS_REJECTED], true)) {
                throw ValidationException::withMessages(['status' => 'Chỉ có thể chỉnh sửa thực đơn Nháp hoặc Không duyệt.']);
            }

            $menu->update([
                'dishes' => $data['dishes'] ?? '',
                'note' => $data['kitchen_notes'] ?? null,
                'estimated_cost' => $data['estimated_cost'] ?? null,
                'status' => Menu::STATUS_DRAFT,
                'reject_reason' => null,
                'submitted_at' => null,
                'approval_deadline' => null,
                'approved_by' => null,
                'approved_at' => null,
            ]);
            $this->auditLog->log('menu', $menu->id, 'edit_menu_draft', $user->id, 'Cập nhật thực đơn nháp.');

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

            $deadline = $this->approvalDeadline($menu->serve_date);
            if (blank($menu->dishes)) {
                throw ValidationException::withMessages(['dishes' => 'Phải bổ sung danh sách món ăn trước khi gửi duyệt.']);
            }
            $firstSubmittedAt = $menu->first_submitted_at ?? $menu->submitted_at ?? now();
            if ($menu->serve_date->isBefore(today())) {
                throw ValidationException::withMessages(['status' => 'Không thể gửi duyệt thực đơn của ngày đã qua.']);
            }

            $menu->update([
                'status' => Menu::STATUS_PENDING,
                'submitted_by' => $user->id,
                'first_submitted_at' => $firstSubmittedAt,
                'submitted_at' => now(),
                'approval_deadline' => $deadline,
                'is_late_submit' => $firstSubmittedAt->gt($this->submissionDeadline($menu->serve_date)),
                'reject_reason' => null,
            ]);

            $submissionLog = $this->auditLog->log('menu', $menu->id, 'submit_menu', $user->id, 'Gửi duyệt thực đơn ngày '.$menu->serve_date->toDateString());
            $this->notifications->notifyRole(
                User::ROLE_ADMIN,
                'menu_submitted',
                'Thực đơn chờ duyệt',
                'Bếp đã gửi thực đơn ngày '.$menu->serve_date->format('d/m/Y').' để duyệt.',
                'menu_'.$menu->id.'_submission_'.$submissionLog->id
            );

            return $menu->refresh();
        });
    }

    public function approve(string $date, User $user): Menu
    {
        $this->syncApprovalDeadlines($date);

        return DB::transaction(function () use ($date, $user): Menu {
            $menu = Menu::query()->whereDate('serve_date', $date)->where('shift', 'lunch')->lockForUpdate()->firstOrFail();
            $this->assertPendingAndInTime($menu);

            $menu->update([
                'status' => Menu::STATUS_APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
                'is_late_approve' => now()->gt($this->approvalDeadline($menu->serve_date)),
            ]);
            MenuPublication::updateOrCreate(
                ['serve_date' => $menu->serve_date->toDateString(), 'shift' => 'lunch'],
                [
                    'source_menu_id' => $menu->id,
                    'source_type' => 'approved',
                    'dishes_snapshot' => $menu->dishes,
                    'published_at' => now(),
                ]
            );

            if ($menu->submitted_by) {
                $this->notifications->send($menu->submitted_by, 'menu_approved', 'Thực đơn đã được duyệt', 'Thực đơn ngày '.$menu->serve_date->format('d/m/Y').' đã được duyệt và công bố.', 'menu_approved_'.$menu->id);
            }

            $this->auditLog->log('menu', $menu->id, 'approve_menu', $user->id, 'Phê duyệt và công bố thực đơn.');

            return $menu->refresh();
        });
    }

    public function reject(string $date, User $user, array $data): Menu
    {
        $reason = trim((string) ($data['rejection_reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'Vui lòng nhập lý do không duyệt.']);
        }

        $this->syncApprovalDeadlines($date);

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

            $this->auditLog->log('menu', $menu->id, 'reject_menu', $user->id, "Không duyệt thực đơn: {$reason}");

            return $menu->refresh();
        });
    }

    public function submissionDeadline(Carbon $serveDate): Carbon
    {
        return $serveDate->copy()->startOfWeek(Carbon::MONDAY)->subDays(4)->setTime(17, 0);
    }

    public function approvalDeadline(Carbon $serveDate): Carbon
    {
        return $serveDate->copy()->startOfWeek(Carbon::MONDAY)->subDays(2)->setTime(17, 0);
    }

    public function syncApprovalDeadlines(?string $date = null): int
    {
        $query = Menu::query()->whereIn('status', [Menu::STATUS_PENDING, Menu::STATUS_EXPIRED]);
        if ($date !== null) {
            $query->whereDate('serve_date', $date);
        }
        $changed = 0;
        foreach ($query->get() as $menu) {
            $changed += (int) DB::transaction(function () use ($menu): bool {
                $locked = Menu::query()->whereKey($menu->id)->lockForUpdate()->firstOrFail();
                if (! in_array($locked->status, [Menu::STATUS_PENDING, Menu::STATUS_EXPIRED], true)) {
                    return false;
                }
                $deadline = $this->approvalDeadline($locked->serve_date);
                $updates = [];
                if (! $locked->approval_deadline?->equalTo($deadline)) {
                    $updates['approval_deadline'] = $deadline;
                }
                if ($locked->status === Menu::STATUS_EXPIRED && ! $locked->serve_date->isBefore(today())) {
                    $updates['status'] = Menu::STATUS_PENDING;
                    $this->auditLog->log('menu', $locked->id, 'restore_weekly_review', null, 'Áp dụng hạn duyệt mềm theo tuần; khôi phục bản chờ duyệt chưa đến ngày ăn.');
                }
                if ($updates === []) {
                    return false;
                }
                $locked->update($updates);

                return true;
            });
        }

        return $changed;
    }

    private function assertPendingAndInTime(Menu $menu): void
    {
        if ($menu->status !== Menu::STATUS_PENDING) {
            throw ValidationException::withMessages(['status' => 'Thực đơn không ở trạng thái Chờ duyệt.']);
        }
        if ($menu->serve_date->isBefore(today())) {
            throw ValidationException::withMessages(['status' => 'Không thể xử lý thực đơn của ngày đã qua.']);
        }
    }
}
