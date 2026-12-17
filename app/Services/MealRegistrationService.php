<?php

namespace App\Services;

use App\Models\MealRegistration;
use App\Models\MealTransfer;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MealRegistrationService
{
    public function __construct(
        protected AuditLogService $auditLog,
        protected SettingsService $settings,
        protected ServiceCalendarService $calendar,
    ) {}

    /** Khung đăng ký ngày D: từ 00:00 ngày D−N đến hết hạn chốt (mặc định 08:00:00) ngày D (DK02). */
    public function registrationWindow(Carbon $date): array
    {
        $date = $date->copy()->startOfDay();

        return [
            $date->copy()->subDays($this->settings->int('registration_open_days', $date))->startOfDay(),
            $this->settings->cutoffAt($date),
        ];
    }

    public function canRegisterOn(Carbon $date, ?Carbon $now = null): bool
    {
        $now ??= now();
        [$start, $end] = $this->registrationWindow($date);

        return $now->gte($start) && $now->lte($end) && $this->calendar->isOpen($date);
    }

    public function register(User $user, string $serveDate, ?Carbon $now = null): MealRegistration
    {
        $now = $now ?? now();
        $date = Carbon::parse($serveDate)->startOfDay();
        app(TimeSyncService::class)->syncTimeBasedStatuses($now);

        if ($user->isLocked() || $user->status !== User::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['user' => 'Tài khoản chưa hoạt động hoặc đã bị khóa.']);
        }

        $this->calendar->assertOpen($date);

        [$windowStart, $windowEnd] = $this->registrationWindow($date);
        if ($now->lt($windowStart) || $now->gt($windowEnd)) {
            throw ValidationException::withMessages([
                'serve_date' => 'Chỉ được đăng ký từ 00:00 ngày '.$windowStart->format('d/m/Y').' đến hết '.$windowEnd->format('H:i').' ngày '.$date->format('d/m/Y').'.',
            ]);
        }

        return DB::transaction(function () use ($user, $date): MealRegistration {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->isLocked() || $lockedUser->status !== User::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['user' => 'Tài khoản chưa hoạt động hoặc đã bị khóa.']);
            }
            $this->calendar->assertOpen($date);

            $exists = MealRegistration::query()
                ->where('user_id', $lockedUser->id)
                ->whereDate('serve_date', $date->toDateString())
                ->where('shift', 'lunch')
                ->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN, MealRegistration::STATUS_NO_SHOW])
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
            // Đóng yêu cầu nhượng/chờ còn mở của suất (nếu có).
            MealTransfer::query()->where('meal_registration_id', $lockedMeal->id)
                ->whereIn('status', [MealTransfer::STATUS_WAITING, MealTransfer::STATUS_PENDING_ACCEPT])
                ->update(['status' => MealTransfer::STATUS_CANCELLED, 'responded_at' => $now]);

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

    /**
     * DK05: đổi ngày = hủy suất cũ rồi đăng ký suất mới theo điều kiện riêng.
     * Nếu đăng ký mới thất bại, không tự khôi phục suất đã hủy; báo rõ kết quả từng thao tác.
     *
     * @return array{cancelled: bool, cancel_message: string, registered: bool, register_message: string, meal: ?MealRegistration}
     */
    public function changeDate(MealRegistration $meal, User $user, string $newDate, ?Carbon $now = null): array
    {
        $now ??= now();
        $target = Carbon::parse($newDate)->startOfDay();
        if ($target->isSameDay($meal->serve_date)) {
            throw ValidationException::withMessages(['new_date' => 'Ngày mới phải khác ngày ăn hiện tại.']);
        }

        $this->cancel($meal, $user, $now);
        $result = [
            'cancelled' => true,
            'cancel_message' => 'Đã hủy suất ngày '.$meal->serve_date->format('d/m/Y').'.',
            'registered' => false,
            'register_message' => '',
            'meal' => null,
        ];

        try {
            $newMeal = $this->register($user, $target->toDateString(), $now);
            $result['registered'] = true;
            $result['meal'] = $newMeal;
            $result['register_message'] = 'Đã đăng ký suất ngày '.$target->format('d/m/Y').'.';
            $this->auditLog->log('meal_registration', $newMeal->id, 'change_meal_date', $user->id,
                'Đổi ngày ăn từ '.$meal->serve_date->format('d/m/Y').' sang '.$target->format('d/m/Y'),
                ['serve_date' => $meal->serve_date->toDateString(), 'user_id' => $user->id],
                ['serve_date' => $target->toDateString(), 'user_id' => $user->id, 'status' => MealRegistration::STATUS_REGISTERED]);
        } catch (ValidationException $exception) {
            $result['register_message'] = 'Không đăng ký được suất ngày '.$target->format('d/m/Y').': '.collect($exception->errors())->flatten()->first().' Suất cũ đã hủy không được tự khôi phục.';
        }

        return $result;
    }

    /** CI01, UC-4.3 A2: chỉ chủ suất yêu cầu cấp lại khi mất/lộ mã; vô hiệu mã cũ, cấp mã mới và ghi nhật ký. */
    public function regenerateQR(MealRegistration $meal, User $user, ?Carbon $now = null): string
    {
        $now ??= now();
        app(TimeSyncService::class)->syncTimeBasedStatuses($now);

        return DB::transaction(function () use ($meal, $user, $now): string {
            $locked = MealRegistration::query()->whereKey($meal->id)->lockForUpdate()->firstOrFail();
            if ($locked->user_id !== $user->id) {
                throw ValidationException::withMessages(['meal' => 'Chỉ chủ suất được yêu cầu cấp lại mã QR.']);
            }
            if ($locked->status !== MealRegistration::STATUS_REGISTERED || $locked->checkin()->exists()) {
                throw ValidationException::withMessages(['meal' => 'Chỉ cấp lại mã cho suất Đã đăng ký và chưa nhận.']);
            }
            if ($now->greaterThan($this->settings->distributionEndAt($locked->serve_date))) {
                throw ValidationException::withMessages(['meal' => 'Đã hết giờ phát suất, không thể cấp lại mã.']);
            }

            $token = $this->generateQrToken();
            $locked->update([
                'qr_token' => $token,
                'qr_expires_at' => Carbon::parse($locked->serve_date)->endOfDay(),
            ]);
            $this->auditLog->log('meal_registration', $locked->id, 'reissue_qr', $user->id,
                'Cấp lại mã QR do mất hoặc lộ mã; mã cũ đã bị vô hiệu.',
                ['status' => $locked->status, 'user_id' => $user->id, 'serve_date' => $locked->serve_date->toDateString()],
                ['status' => $locked->status, 'user_id' => $user->id, 'serve_date' => $locked->serve_date->toDateString()]);

            return $token;
        });
    }

    protected function generateQrToken(): string
    {
        return 'QR-'.strtoupper(Str::random(24));
    }
}
