<?php

namespace App\Services;

use App\Models\MealRegistration;
use App\Models\MealTransfer;
use App\Models\ServiceCalendar;
use App\Models\User;
use App\Models\Waitlist;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserAccountService
{
    public function __construct(
        protected AuditLogService $auditLog,
        protected TimeSyncService $timeSync,
        protected NotificationService $notifications
    ) {}

    public function createUser(array $data, int $actorId): User
    {
        $user = User::create([
            'employee_code' => $data['employee_code'],
            'full_name' => $data['full_name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'status' => User::STATUS_ACTIVE,
            'department_id' => $data['department_id'] ?? null,
        ]);

        $this->auditLog->log('user', $user->id, 'create_user', $actorId, "Tạo tài khoản {$user->employee_code} ({$user->role})");

        return $user;
    }

    public function updateUser(User $user, array $data, int $actorId): User
    {
        $user->update([
            'full_name' => $data['full_name'] ?? $user->full_name,
            'email' => $data['email'] ?? $user->email,
            'role' => $data['role'] ?? $user->role,
            'department_id' => array_key_exists('department_id', $data) ? $data['department_id'] : $user->department_id,
        ]);

        $this->auditLog->log('user', $user->id, 'update_user', $actorId, "Cập nhật thông tin tài khoản {$user->employee_code}");

        return $user;
    }

    public function lockUser(User $target, int $actorId): void
    {
        if ($target->id === $actorId) {
            throw ValidationException::withMessages([
                'user' => 'Không thể tự khóa tài khoản Admin đang đăng nhập.',
            ]);
        }

        $this->timeSync->syncTimeBasedStatuses();

        DB::transaction(function () use ($target, $actorId): void {
            $lockedTarget = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            // TKH06: không khóa Admin hoạt động cuối cùng.
            if ($lockedTarget->hasRole(User::ROLE_ADMIN) && $lockedTarget->status === User::STATUS_ACTIVE
                && User::query()->where('role', User::ROLE_ADMIN)->where('status', User::STATUS_ACTIVE)->whereKeyNot($lockedTarget->id)->count() === 0) {
                throw ValidationException::withMessages(['user' => 'Không thể khóa Admin hoạt động cuối cùng của hệ thống.']);
            }
            $before = $lockedTarget->only(['status']);
            $lockedTarget->update(['status' => User::STATUS_LOCKED]);

            $today = now()->toDateString();
            $meals = MealRegistration::query()
                ->where('user_id', $lockedTarget->id)
                ->where('status', MealRegistration::STATUS_REGISTERED)
                ->whereDate('serve_date', '>=', $today)
                ->lockForUpdate()
                ->get();

            foreach ($meals as $meal) {
                $calendar = ServiceCalendar::query()->whereDate('date', $meal->serve_date)->first();
                $meal->update([
                    'status' => MealRegistration::STATUS_CANCELLED,
                    'qr_token' => null,
                    'qr_expires_at' => null,
                    'cancelled_at' => now(),
                ]);

                $afterCount = $calendar?->meal_count_closed_at !== null;
                $this->auditLog->log(
                    'meal_registration',
                    $meal->id,
                    $afterCount ? 'cancel_after_meal_count_close' : 'cancel_before_meal_count_close',
                    $actorId,
                    $afterCount
                        ? 'Hủy suất sau khi chốt số lượng; giữ nguyên số suất đã chốt.'
                        : 'Hủy suất trước khi chốt số lượng.',
                    ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $lockedTarget->id],
                    ['status' => MealRegistration::STATUS_CANCELLED, 'is_subsidized' => false]
                );

                $this->notifications->send(
                    $lockedTarget->id,
                    'meal_cancelled_account_locked',
                    'Suất ăn đã được hủy',
                    'Suất ăn ngày '.$meal->serve_date->format('d/m/Y').' đã bị hủy do tài khoản bị khóa.',
                    'locked_meal_'.$meal->id
                );
            }

            $openTransfers = MealTransfer::query()
                ->where(function ($query) use ($lockedTarget): void {
                    $query->where('from_user_id', $lockedTarget->id)->orWhere('to_user_id', $lockedTarget->id);
                })
                ->whereIn('status', [MealTransfer::STATUS_WAITING, MealTransfer::STATUS_PENDING_ACCEPT])
                ->lockForUpdate()
                ->get();

            foreach ($openTransfers as $transfer) {
                $transfer->update(['status' => MealTransfer::STATUS_CANCELLED, 'responded_at' => now()]);
                $otherUserId = $transfer->from_user_id === $lockedTarget->id ? $transfer->to_user_id : $transfer->from_user_id;
                if ($otherUserId) {
                    $this->notifications->send($otherUserId, 'transfer_cancelled_account_locked', 'Yêu cầu nhượng đã đóng', 'Yêu cầu nhượng đã được đóng do tài khoản liên quan bị khóa.', 'locked_transfer_'.$transfer->id);
                }
            }

            Waitlist::query()->where('user_id', $lockedTarget->id)->where('status', Waitlist::STATUS_WAITING)
                ->update(['status' => Waitlist::STATUS_CANCELLED]);
            DB::table('sessions')->where('user_id', $lockedTarget->id)->delete();

            $this->auditLog->log(
                'user',
                $lockedTarget->id,
                'lock_user',
                $actorId,
                "Khóa tài khoản {$lockedTarget->employee_code}; đồng bộ suất ăn, nhượng suất, hàng chờ và phiên đăng nhập.",
                $before,
                ['status' => User::STATUS_LOCKED]
            );
        });
    }

    public function unlockUser(User $target, int $actorId): void
    {
        DB::transaction(function () use ($target, $actorId): void {
            $lockedTarget = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $before = $lockedTarget->only(['status']);
            $lockedTarget->update(['status' => User::STATUS_ACTIVE]);

            $this->auditLog->log(
                'user',
                $lockedTarget->id,
                'unlock_user',
                $actorId,
                "Mở khóa tài khoản {$lockedTarget->employee_code}; không khôi phục suất, mã QR, lời mời hoặc vị trí chờ đã bị hủy.",
                $before,
                ['status' => User::STATUS_ACTIVE]
            );
        });
    }
}
