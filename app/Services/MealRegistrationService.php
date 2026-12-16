<?php

namespace App\Services;

use App\Models\MealRegistration;
use App\Models\ServiceCalendar;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MealRegistrationService
{
    public function __construct(
        protected AuditLogService $auditLog
    ) {}

    public function register(User $user, string $serveDate, ?Carbon $now = null): MealRegistration
    {
        $now = $now ?? now();
        $date = Carbon::parse($serveDate)->startOfDay();

        if ($user->isLocked() || $user->status !== User::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['user' => 'Tài khoản chưa hoạt động hoặc đã bị khóa.']);
        }

        $calendar = ServiceCalendar::whereDate('date', $date->toDateString())->first();
        if ($calendar && ! $calendar->is_open) {
            throw ValidationException::withMessages(['serve_date' => 'Ngày này bếp không phục vụ ('.($calendar->note ?? 'Ngày nghỉ').').']);
        }

        $cutoffTime = SystemSetting::getValue('cutoff_time', '08:00');
        $windowStart = $date->copy()->subDays(7)->startOfDay();
        $windowEnd = Carbon::parse($date->toDateString().' '.$cutoffTime);

        if ($now->lt($windowStart) || $now->gt($windowEnd)) {
            throw ValidationException::withMessages([
                'serve_date' => "Chỉ được đăng ký trong khung [D-7 00:00 → {$cutoffTime} ngày ăn].",
            ]);
        }

        return DB::transaction(function () use ($user, $date): MealRegistration {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->isLocked() || $lockedUser->status !== User::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['user' => 'Tài khoản chưa hoạt động hoặc đã bị khóa.']);
            }

            $exists = MealRegistration::query()
                ->where('user_id', $lockedUser->id)
                ->whereDate('serve_date', $date->toDateString())
                ->where('shift', 'lunch')
                ->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages(['serve_date' => 'Bạn đã có suất ăn hợp lệ cho ngày này.']);
            }

            $meal = MealRegistration::create([
                'user_id' => $lockedUser->id,
                'serve_date' => $date->toDateString(),
                'shift' => 'lunch',
                'status' => MealRegistration::STATUS_REGISTERED,
                'source' => MealRegistration::SOURCE_SELF,
                'qr_token' => $this->generateQrToken(),
                'qr_expires_at' => $date->copy()->endOfDay(),
                'is_subsidized' => false,
            ]);

            $this->auditLog->log(
                'meal_registration',
                $meal->id,
                'register_meal',
                $lockedUser->id,
                'Đăng ký suất ăn ngày '.$date->toDateString(),
                ['status' => null, 'user_id' => $lockedUser->id],
                ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $lockedUser->id, 'serve_date' => $date->toDateString(), 'shift' => 'lunch'],
            );

            return $meal;
        });
    }

    public function cancel(MealRegistration $meal, User $user, ?Carbon $now = null): void
    {
        $now = $now ?? now();

        DB::transaction(function () use ($meal, $user, $now): void {
            $lockedMeal = MealRegistration::query()->whereKey($meal->id)->lockForUpdate()->firstOrFail();
            if ($lockedMeal->user_id !== $user->id) {
                throw ValidationException::withMessages(['meal' => 'Bạn không có quyền hủy suất ăn này.']);
            }
            if ($lockedMeal->status !== MealRegistration::STATUS_REGISTERED) {
                throw ValidationException::withMessages(['meal' => 'Chỉ có thể hủy suất ở trạng thái Đã đăng ký.']);
            }

            $cancelDeadline = Carbon::parse($lockedMeal->serve_date)->startOfDay();
            if ($now->greaterThanOrEqualTo($cancelDeadline)) {
                throw ValidationException::withMessages(['meal' => 'Đã quá hạn hủy suất (trước 00:00 ngày ăn). Sau 08:00 bạn có thể dùng chức năng Nhượng suất.']);
            }

            $lockedMeal->update([
                'status' => MealRegistration::STATUS_CANCELLED,
                'qr_token' => null,
                'qr_expires_at' => null,
                'cancelled_at' => $now,
            ]);

            $this->auditLog->log(
                'meal_registration',
                $lockedMeal->id,
                'cancel_meal',
                $user->id,
                'Hủy suất ăn ngày '.$lockedMeal->serve_date->toDateString(),
                ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $user->id, 'serve_date' => $lockedMeal->serve_date->toDateString()],
                ['status' => MealRegistration::STATUS_CANCELLED, 'user_id' => $user->id, 'serve_date' => $lockedMeal->serve_date->toDateString(), 'shift' => 'lunch'],
            );
        });
    }

    public function regenerateQR(MealRegistration $meal, User $user): string
    {
        if ($meal->user_id !== $user->id || $meal->status !== MealRegistration::STATUS_REGISTERED) {
            throw ValidationException::withMessages(['meal' => 'Không thể cấp lại mã QR cho suất ăn này.']);
        }

        $token = $this->generateQrToken();
        $meal->update([
            'qr_token' => $token,
            'qr_expires_at' => Carbon::parse($meal->serve_date)->endOfDay(),
        ]);

        return $token;
    }

    protected function generateQrToken(): string
    {
        return 'QR-'.strtoupper(Str::random(24));
    }
}
