<?php

namespace App\Services;

use App\Models\DailyMenu;
use App\Models\MenuApprovalLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class DailyMenuService
{
    public function __construct(private readonly MenuNotificationService $notifications) {}

    public function saveDraft(User $user, array $data): void
    {
        if (blank($data['breakfast'] ?? null) && blank($data['lunch'] ?? null) && blank($data['dinner'] ?? null)) {
            throw ValidationException::withMessages([
                'lunch' => 'Vui lòng nhập ít nhất một nội dung thực đơn.',
            ]);
        }

        DailyMenu::updateOrCreate(
            ['menu_date' => $data['menu_date']],
            [
                'breakfast' => $data['breakfast'] ?? '',
                'lunch' => $data['lunch'] ?? '',
                'dinner' => $data['dinner'] ?? '',
                'kitchen_notes' => $data['kitchen_notes'] ?? null,
                'approval_status' => 'draft',
                'created_by' => $user->id,
                'submitted_by' => null,
                'submitted_at' => null,
                'approved_by' => null,
                'approved_at' => null,
                'rejection_reason' => null,
                'is_expired' => false,
                'approval_deadline' => null,
                'admin_note' => null,
            ]
        );
    }

    public function submit(string $date, User $user): void
    {
        $menu = DailyMenu::whereDate('menu_date', $date)->firstOrFail();
        if (! in_array($menu->approval_status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages([
                'approval_status' => 'Chỉ có thể gửi duyệt thực đơn ở trạng thái nháp hoặc bị từ chối.',
            ]);
        }
        $menu->update([
            'approval_status' => 'pending_approval',
            'submitted_by' => $user->id,
            'submitted_at' => now(),
            'approval_deadline' => Carbon::parse($date)->subDay()->setTime(8, 0),
            'approved_by' => null,
            'approved_at' => null,
            'rejection_reason' => null,
            'is_expired' => false,
            'admin_note' => null,
        ]);
        MenuApprovalLog::create([
            'menu_id' => null,
            'menu_date' => $date,
            'action' => 'submitted',
            'action_by' => $user->id,
            'created_at' => now(),
        ]);
        $this->notifications->notify(
            'admin',
            'menu_submitted',
            'Thực đơn chờ duyệt',
            "Bếp đã gửi thực đơn ngày {$date} để duyệt.",
            $date
        );
    }

    public function approve(string $date, User $user, array $data = []): bool
    {
        $menu = DailyMenu::whereDate('menu_date', $date)->firstOrFail();
        if ($menu->is_expired || ($menu->approval_deadline && $menu->approval_deadline->isPast())) {
            if (blank($data['comments'] ?? null)) {
                throw ValidationException::withMessages([
                    'comments' => 'Vui lòng nhập ghi chú cho thực đơn đã hết hạn duyệt.',
                ]);
            }
            $menu->update(['admin_note' => $data['comments'], 'is_expired' => true]);
            MenuApprovalLog::create([
                'menu_date' => $date,
                'action' => 'admin_note',
                'action_by' => $user->id,
                'comments' => $data['comments'],
                'created_at' => now(),
            ]);

            return false;
        }
        if (! in_array($menu->approval_status, ['pending_approval', 'rejected'], true)) {
            throw ValidationException::withMessages([
                'approval_status' => 'Chỉ có thể duyệt thực đơn đang chờ hoặc bị từ chối.',
            ]);
        }

        $menu->update([
            'approval_status' => 'approved',
            'approved_by' => $user->id,
            'approved_at' => now(),
            'rejection_reason' => null,
            'is_expired' => false,
        ]);
        MenuApprovalLog::create([
            'menu_date' => $date,
            'action' => 'approved',
            'action_by' => $user->id,
            'comments' => $data['comments'] ?? null,
            'created_at' => now(),
        ]);
        $this->notifications->notify(
            'kitchen_staff',
            'menu_approved',
            'Thực đơn đã được duyệt',
            "Thực đơn ngày {$date} đã được quản trị viên duyệt.".(! blank($data['comments'] ?? null) ? "\nGhi chú: {$data['comments']}" : ''),
            $date,
            null,
            $menu->submitted_by
        );

        return true;
    }

    public function reject(string $date, User $user, array $data): void
    {
        $menu = DailyMenu::whereDate('menu_date', $date)->firstOrFail();
        if ($menu->approval_status === 'approved') {
            throw ValidationException::withMessages([
                'approval_status' => 'Không thể từ chối thực đơn đã được duyệt.',
            ]);
        }
        $menu->update([
            'approval_status' => 'rejected',
            'approved_by' => null,
            'approved_at' => null,
            'rejection_reason' => $data['rejection_reason'],
        ]);
        MenuApprovalLog::create([
            'menu_date' => $date,
            'action' => 'rejected',
            'action_by' => $user->id,
            'comments' => $data['rejection_reason'],
            'created_at' => now(),
        ]);
        $this->notifications->notify(
            'kitchen_staff',
            'menu_rejected',
            'Thực đơn cần chỉnh sửa',
            "Thực đơn ngày {$date} bị từ chối: {$data['rejection_reason']}",
            $date,
            null,
            $menu->submitted_by
        );
    }

    public function expirePastDeadlines(): int
    {
        $menus = DailyMenu::where('approval_status', 'pending_approval')
            ->where('is_expired', false)
            ->whereNotNull('approval_deadline')
            ->where('approval_deadline', '<', now())
            ->get();

        foreach ($menus as $menu) {
            $menu->update(['is_expired' => true]);
            MenuApprovalLog::create([
                'menu_date' => $menu->menu_date->toDateString(),
                'action' => 'expired',
                'created_at' => now(),
            ]);
            $this->notifications->notify(
                'kitchen_staff',
                'menu_expired',
                'Hết hạn duyệt thực đơn',
                "Thực đơn ngày {$menu->menu_date->toDateString()} đã quá thời hạn duyệt.",
                $menu->menu_date->toDateString()
            );
        }

        return $menus->count();
    }
}
