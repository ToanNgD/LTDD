<?php

namespace App\Services;

use App\Models\MealRegistration;
use App\Models\ServiceCalendar;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminMealOverrideService
{
    public function __construct(private readonly AuditLogService $auditLog) {}

    /**
     * @param  array{student_id: string, action: 'on'|'off', date?: string|null}  $data
     */
    public function apply(User $admin, array $data): string
    {
        return DB::transaction(function () use ($admin, $data): string {
            $user = User::query()->where('employee_code', $data['student_id'])->lockForUpdate()->first();
            if (! $user) {
                throw ValidationException::withMessages([
                    'student_id' => 'Không tìm thấy nhân viên với mã đã nhập.',
                ]);
            }

            $date = $data['date'] ?? Carbon::tomorrow()->toDateString();
            $calendar = ServiceCalendar::query()->whereDate('date', $date)->first();
            if ($data['action'] === 'on' && $calendar && ! $calendar->is_open) {
                throw ValidationException::withMessages(['date' => 'Ngày này không phục vụ suất ăn.']);
            }

            $meal = MealRegistration::query()
                ->where('user_id', $user->id)
                ->whereDate('serve_date', $date)
                ->where('shift', 'lunch')
                ->whereIn('status', [
                    MealRegistration::STATUS_REGISTERED,
                    MealRegistration::STATUS_CHECKED_IN,
                    MealRegistration::STATUS_NO_SHOW,
                ])
                ->lockForUpdate()
                ->first();

            if ($data['action'] === 'on') {
                if ($meal) {
                    throw ValidationException::withMessages(['student_id' => 'Nhân viên đã có suất ăn hiệu lực trong ngày này.']);
                }
                if ($user->isLocked() || $user->status !== User::STATUS_ACTIVE) {
                    throw ValidationException::withMessages(['student_id' => 'Chỉ có thể cấp suất cho tài khoản đang hoạt động.']);
                }

                $meal = MealRegistration::create([
                    'user_id' => $user->id,
                    'serve_date' => $date,
                    'shift' => 'lunch',
                    'status' => MealRegistration::STATUS_REGISTERED,
                    'source' => MealRegistration::SOURCE_SELF,
                    'qr_token' => 'QR-'.strtoupper(Str::random(24)),
                    'qr_expires_at' => Carbon::parse($date)->endOfDay(),
                    'is_subsidized' => false,
                ]);

                $this->auditLog->log(
                    'meal_registration',
                    $meal->id,
                    'admin_override_register',
                    $admin->id,
                    'Admin cấp suất ăn trưa cho nhân viên.',
                    ['status' => 'none', 'user_id' => $user->id],
                    ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $user->id, 'serve_date' => $date, 'shift' => 'lunch'],
                );
            } else {
                if (! $meal || $meal->status !== MealRegistration::STATUS_REGISTERED) {
                    throw ValidationException::withMessages(['student_id' => 'Chỉ có thể tắt suất đang ở trạng thái Đã đăng ký.']);
                }

                $previousStatus = $meal->status;
                $meal->update([
                    'status' => MealRegistration::STATUS_CANCELLED,
                    'qr_token' => null,
                    'qr_expires_at' => null,
                    'cancelled_at' => now(),
                ]);

                $this->auditLog->log(
                    'meal_registration',
                    $meal->id,
                    'admin_override_cancel',
                    $admin->id,
                    'Admin hủy suất ăn trưa cho nhân viên.',
                    ['status' => $previousStatus, 'user_id' => $user->id, 'serve_date' => $date],
                    ['status' => MealRegistration::STATUS_CANCELLED, 'user_id' => $user->id, 'serve_date' => $date],
                );
            }

            return $user->full_name ?: $user->employee_code;
        });
    }
}
