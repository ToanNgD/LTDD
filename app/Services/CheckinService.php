<?php

namespace App\Services;

use App\Models\MealCheckin;
use App\Models\MealRegistration;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckinService
{
    public function __construct(
        protected TimeSyncService $timeSync,
        protected AuditLogService $auditLog
    ) {}

    /**
     * @param  array{employee_code: string, reason: string}  $data
     */
    public function checkIn(User $kitchenUser, array $data, ?Carbon $now = null): MealRegistration
    {
        $now = $now ?? now();
        $this->timeSync->syncTimeBasedStatuses($now);

        $employee = User::query()
            ->where('employee_code', $data['employee_code'])
            ->where('status', User::STATUS_ACTIVE)
            ->first();

        if (! $employee) {
            throw ValidationException::withMessages(['employee_code' => 'Không tìm thấy nhân viên đang hoạt động với mã này.']);
        }

        $meal = MealRegistration::query()
            ->where('user_id', $employee->id)
            ->whereDate('serve_date', $now->toDateString())
            ->where('shift', 'lunch')
            ->where('status', MealRegistration::STATUS_REGISTERED)
            ->first();

        if (! $meal) {
            throw ValidationException::withMessages(['employee_code' => 'Nhân viên chưa có suất đã đăng ký còn hiệu lực hôm nay.']);
        }

        return $this->checkinManual($meal->id, $kitchenUser, $data['reason'], $now);
    }

    public function checkinByQr(string $qrToken, User $kitchenUser, ?Carbon $now = null): MealRegistration
    {
        $now = $now ?? now();
        $this->timeSync->syncTimeBasedStatuses($now);

        $meal = MealRegistration::with('user.department', 'checkin')
            ->where('qr_token', $qrToken)
            ->first();

        if (! $meal) {
            throw ValidationException::withMessages(['qr_token' => 'Mã QR không hợp lệ hoặc đã hết hiệu lực.']);
        }

        if ($meal->status === MealRegistration::STATUS_CHECKED_IN) {
            $time = $meal->checkin?->checked_at?->format('H:i:s d/m/Y') ?? '';
            throw ValidationException::withMessages(['qr_token' => "Suất ăn đã được quét check-in lúc {$time}."]);
        }

        if ($meal->status !== MealRegistration::STATUS_REGISTERED || ! $meal->serve_date->isSameDay($now)) {
            throw ValidationException::withMessages(['qr_token' => 'Suất ăn không hợp lệ để check-in hôm nay.']);
        }

        $this->assertWithinDistributionWindow($meal, $now);

        return DB::transaction(function () use ($meal, $kitchenUser, $now, $qrToken): MealRegistration {
            $lockedMeal = MealRegistration::query()->whereKey($meal->id)->lockForUpdate()->firstOrFail();
            if ($lockedMeal->qr_token !== $qrToken || $lockedMeal->status !== MealRegistration::STATUS_REGISTERED || ! $lockedMeal->serve_date->isSameDay($now)) {
                throw ValidationException::withMessages(['qr_token' => 'Suất ăn đã được xử lý hoặc không còn hợp lệ hôm nay.']);
            }
            $this->assertWithinDistributionWindow($lockedMeal, $now);
            $lockedMeal->update([
                'status' => MealRegistration::STATUS_CHECKED_IN,
                'qr_token' => null,
                'qr_expires_at' => null,
                'is_subsidized' => true,
            ]);

            MealCheckin::create([
                'meal_registration_id' => $lockedMeal->id,
                'method' => MealCheckin::METHOD_QR,
                'is_override' => false,
                'checked_by' => $kitchenUser->id,
                'checked_at' => $now,
            ]);

            $this->auditLog->log(
                'meal_checkin',
                $lockedMeal->id,
                'qr_checkin',
                $kitchenUser->id,
                'Check-in bằng mã QR.',
                ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $lockedMeal->user_id, 'serve_date' => $lockedMeal->serve_date->toDateString()],
                ['status' => MealRegistration::STATUS_CHECKED_IN, 'user_id' => $lockedMeal->user_id, 'serve_date' => $lockedMeal->serve_date->toDateString(), 'shift' => $lockedMeal->shift],
            );

            return $lockedMeal->fresh(['user.department', 'checkin']);
        });
    }

    public function checkinManual(int $mealId, User $kitchenUser, string $reason, ?Carbon $now = null): MealRegistration
    {
        $now = $now ?? now();
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Bắt buộc chọn/nhập lý do check-in thủ công.']);
        }

        return DB::transaction(function () use ($mealId, $kitchenUser, $reason, $now): MealRegistration {
            $meal = MealRegistration::query()->whereKey($mealId)->lockForUpdate()->firstOrFail();
            if ($meal->status !== MealRegistration::STATUS_REGISTERED) {
                throw ValidationException::withMessages(['meal' => 'Suất ăn không ở trạng thái Đã đăng ký.']);
            }

            $this->assertWithinDistributionWindow($meal, $now);
            $meal->update([
                'status' => MealRegistration::STATUS_CHECKED_IN,
                'qr_token' => null,
                'qr_expires_at' => null,
                'is_subsidized' => true,
            ]);

            MealCheckin::create([
                'meal_registration_id' => $meal->id,
                'method' => MealCheckin::METHOD_MANUAL,
                'reason' => $reason,
                'is_override' => false,
                'checked_by' => $kitchenUser->id,
                'checked_at' => $now,
            ]);

            $this->auditLog->log(
                'meal_checkin',
                $meal->id,
                'manual_checkin',
                $kitchenUser->id,
                "Check-in thủ công: {$reason}",
                ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $meal->user_id, 'serve_date' => $meal->serve_date->toDateString()],
                ['status' => MealRegistration::STATUS_CHECKED_IN, 'user_id' => $meal->user_id, 'serve_date' => $meal->serve_date->toDateString(), 'shift' => $meal->shift],
            );

            return $meal->fresh(['user.department', 'checkin']);
        });
    }

    public function overrideNoShow(int $mealId, User $kitchenUser, string $reason, ?Carbon $now = null): MealRegistration
    {
        abort_unless($kitchenUser->hasRole(User::ROLE_KITCHEN, User::ROLE_ADMIN), 403);
        $now = $now ?? now();
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Bắt buộc nhập lý do ghi đè No-show.']);
        }

        return DB::transaction(function () use ($mealId, $kitchenUser, $reason, $now): MealRegistration {
            $meal = MealRegistration::query()->whereKey($mealId)->lockForUpdate()->firstOrFail();
            if ($meal->status !== MealRegistration::STATUS_NO_SHOW) {
                throw ValidationException::withMessages(['meal' => 'Chỉ có thể ghi đè suất ở trạng thái No-show.']);
            }

            if (! $meal->serve_date->isSameDay($now)) {
                throw ValidationException::withMessages(['meal' => 'Chỉ được ghi đè No-show trong cùng ngày ăn.']);
            }

            if ($meal->shift !== 'lunch' || $meal->user?->status !== User::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['meal' => 'Suất ăn hoặc tài khoản không còn hợp lệ để xác nhận nhận muộn.']);
            }

            $windowEnd = $this->timeSync->getShiftStartTime($meal->serve_date->copy())
                ->addMinutes((int) SystemSetting::getValue('distribution_minutes', '60'));
            if ($now->lessThanOrEqualTo($windowEnd)) {
                throw ValidationException::withMessages(['meal' => 'Vẫn trong giờ phát suất. Hãy dùng check-in thông thường.']);
            }

            if ($meal->checkin()->exists()) {
                throw ValidationException::withMessages(['meal' => 'Suất này đã có lịch sử check-in.']);
            }

            $meal->update([
                'status' => MealRegistration::STATUS_CHECKED_IN,
                'is_subsidized' => true,
                'qr_token' => null,
                'qr_expires_at' => null,
            ]);

            MealCheckin::create([
                'meal_registration_id' => $meal->id,
                'method' => MealCheckin::METHOD_MANUAL,
                'reason' => $reason,
                'is_override' => true,
                'checked_by' => $kitchenUser->id,
                'checked_at' => $now,
            ]);

            $this->auditLog->log(
                'meal_checkin',
                $meal->id,
                'override_no_show',
                $kitchenUser->id,
                "Ghi đè No-show: {$reason}",
                ['status' => MealRegistration::STATUS_NO_SHOW, 'user_id' => $meal->user_id, 'serve_date' => $meal->serve_date->toDateString()],
                ['status' => MealRegistration::STATUS_CHECKED_IN, 'user_id' => $meal->user_id, 'serve_date' => $meal->serve_date->toDateString(), 'shift' => $meal->shift],
            );

            return $meal->fresh(['user.department', 'checkin']);
        });
    }

    public function undo(MealRegistration $meal, User $kitchenUser, ?Carbon $now = null): void
    {
        $now = $now ?? now();

        DB::transaction(function () use ($meal, $kitchenUser, $now): void {
            $lockedMeal = MealRegistration::query()->whereKey($meal->id)->lockForUpdate()->firstOrFail();

            if ($lockedMeal->status !== MealRegistration::STATUS_CHECKED_IN) {
                throw ValidationException::withMessages(['meal' => 'Chỉ có thể hoàn tác suất đã check-in.']);
            }

            $shiftStart = $this->timeSync->getShiftStartTime(Carbon::parse($lockedMeal->serve_date));
            $windowEnd = $shiftStart->copy()->addMinutes((int) SystemSetting::getValue('distribution_minutes', '60'));

            if (! $lockedMeal->serve_date->isSameDay($now) || $now->greaterThan($windowEnd)) {
                throw ValidationException::withMessages(['meal' => 'Chỉ có thể hoàn tác trong ngày ăn và trong khung giờ phát suất.']);
            }

            $checkin = MealCheckin::query()->where('meal_registration_id', $lockedMeal->id)->lockForUpdate()->first();
            if (! $checkin) {
                throw ValidationException::withMessages(['meal' => 'Không tìm thấy lịch sử check-in để hoàn tác.']);
            }

            $checkin->delete();
            $lockedMeal->update([
                'status' => MealRegistration::STATUS_REGISTERED,
                'qr_token' => 'QR-'.strtoupper(Str::random(24)),
                'qr_expires_at' => $lockedMeal->serve_date->copy()->endOfDay(),
                'is_subsidized' => false,
            ]);

            $this->auditLog->log(
                'meal_registration',
                $lockedMeal->id,
                'undo_checkin',
                $kitchenUser->id,
                'Hoàn tác check-in trong thời gian phát suất.',
                ['status' => MealRegistration::STATUS_CHECKED_IN, 'user_id' => $lockedMeal->user_id, 'serve_date' => $lockedMeal->serve_date->toDateString()],
                ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $lockedMeal->user_id, 'serve_date' => $lockedMeal->serve_date->toDateString(), 'shift' => $lockedMeal->shift],
            );
        });
    }

    protected function assertWithinDistributionWindow(MealRegistration $meal, Carbon $now): void
    {
        if ($meal->shift !== 'lunch' || ! $meal->serve_date->isSameDay($now) || $meal->user?->status !== User::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['meal' => 'Suất hoặc tài khoản không hợp lệ để nhận suất hôm nay.']);
        }
        $shiftStart = $this->timeSync->getShiftStartTime(Carbon::parse($meal->serve_date));
        $distributionMinutes = (int) SystemSetting::getValue('distribution_minutes', '60');
        $windowEnd = $shiftStart->copy()->addMinutes($distributionMinutes);

        if ($now->lt($shiftStart) || $now->gt($windowEnd)) {
            throw ValidationException::withMessages([
                'window' => "Ngoài khung giờ phát cơm ({$shiftStart->format('H:i')} - {$windowEnd->format('H:i')}).",
            ]);
        }
    }
}
