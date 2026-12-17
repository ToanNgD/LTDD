<?php

namespace App\Services;

use App\Models\MealCheckin;
use App\Models\MealQrToken;
use App\Models\MealRegistration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Check-in QR/thủ công và ghi đè No-show (CI02–CI06, NS03–NS04).
 * Quy trình hai bước: tra cứu/đối chiếu danh tính (preview) → xác nhận phát suất (confirm).
 * Chỉ tài khoản Bếp được check-in và ghi đè; không có thao tác hoàn tác check-in.
 */
class CheckinService
{
    public function __construct(
        protected TimeSyncService $timeSync,
        protected AuditLogService $auditLog,
        protected NotificationService $notifications,
        protected SettingsService $settings,
    ) {}

    /** Tra cứu suất theo QR để Bếp đối chiếu danh tính; không thay đổi dữ liệu. */
    public function previewQr(string $qrToken, User $kitchenUser, ?Carbon $now = null): MealRegistration
    {
        $this->assertKitchen($kitchenUser);
        $now = $now ?? now();
        $this->timeSync->syncTimeBasedStatuses($now);

        return $this->resolveQrMeal(trim($qrToken), $now);
    }

    /**
     * Tra cứu thủ công theo mã hoặc tên (CI04). Trả về danh sách suất hợp lệ hôm nay.
     *
     * @return Collection<int, MealRegistration>
     */
    public function searchManual(string $term, User $kitchenUser, ?Carbon $now = null): Collection
    {
        $this->assertKitchen($kitchenUser);
        $now = $now ?? now();
        $this->timeSync->syncTimeBasedStatuses($now);
        $term = trim($term);
        if ($term === '') {
            throw ValidationException::withMessages(['employee_code' => 'Nhập mã nhân viên hoặc họ tên để tìm suất.']);
        }

        $meals = MealRegistration::query()->with(['user.department', 'checkin'])
            ->whereDate('serve_date', $now->toDateString())
            ->where('shift', 'lunch')
            ->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN])
            ->whereHas('user', fn ($query) => $query->where(fn ($inner) => $inner->where('employee_code', $term)->orWhere('full_name', 'like', '%'.$term.'%')))
            ->limit(20)->get();

        if ($meals->isEmpty()) {
            throw ValidationException::withMessages(['employee_code' => 'Không tìm thấy suất ăn hôm nay của nhân viên có mã hoặc tên "'.$term.'".']);
        }

        return $meals;
    }

    /** Thông tin hiển thị để đối chiếu danh tính (CI03). */
    public function describe(MealRegistration $meal): array
    {
        $user = $meal->user;

        return [
            'id' => $meal->id,
            'employee_name' => $user?->full_name,
            'employee_code' => $user?->employee_code,
            'department' => $user?->department?->name,
            'photo_url' => $user?->avatar_path ? Storage::disk('public')->url($user->avatar_path) : null,
            'serve_date' => $meal->serve_date->format('d/m/Y'),
            'status' => $meal->status,
            'status_label' => $meal->statusLabel(),
            'checked_at' => $meal->checkin?->checked_at?->format('H:i:s'),
        ];
    }

    public function checkinByQr(string $qrToken, User $kitchenUser, ?Carbon $now = null): MealRegistration
    {
        $this->assertKitchen($kitchenUser);
        $now = $now ?? now();
        $this->timeSync->syncTimeBasedStatuses($now);
        $qrToken = trim($qrToken);
        $meal = $this->resolveQrMeal($qrToken, $now);

        return DB::transaction(function () use ($meal, $kitchenUser, $now, $qrToken): MealRegistration {
            $lockedMeal = MealRegistration::query()->with('user')->whereKey($meal->id)->lockForUpdate()->firstOrFail();
            if ($lockedMeal->qr_token !== $qrToken || $lockedMeal->status !== MealRegistration::STATUS_REGISTERED || ! $lockedMeal->serve_date->isSameDay($now)) {
                throw ValidationException::withMessages(['qr_token' => 'Suất ăn vừa được xử lý ở thao tác khác hoặc không còn hợp lệ. Không phát khay; hãy quét lại để kiểm tra.']);
            }
            $this->assertWithinDistributionWindow($lockedMeal, $now);

            return $this->recordCheckin($lockedMeal, $kitchenUser, MealCheckin::METHOD_QR, null, $now, 'qr_checkin', 'Check-in bằng mã QR.');
        });
    }

    public function checkinManual(int $mealId, User $kitchenUser, string $reason, ?Carbon $now = null): MealRegistration
    {
        $this->assertKitchen($kitchenUser);
        $now = $now ?? now();
        $this->timeSync->syncTimeBasedStatuses($now);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Bắt buộc chọn/nhập lý do check-in thủ công.']);
        }

        return DB::transaction(function () use ($mealId, $kitchenUser, $reason, $now): MealRegistration {
            $meal = MealRegistration::query()->with(['user', 'checkin'])->whereKey($mealId)->lockForUpdate()->firstOrFail();
            if ($meal->status === MealRegistration::STATUS_CHECKED_IN) {
                throw ValidationException::withMessages(['meal' => 'Suất đã được nhận lúc '.($meal->checkin?->checked_at?->format('H:i:s d/m/Y') ?? '').'; không phát thêm khay.']);
            }
            if ($meal->status !== MealRegistration::STATUS_REGISTERED) {
                throw ValidationException::withMessages(['meal' => 'Suất ăn đang ở trạng thái '.$meal->statusLabel().', không thể check-in.']);
            }
            $this->assertWithinDistributionWindow($meal, $now);

            return $this->recordCheckin($meal, $kitchenUser, MealCheckin::METHOD_MANUAL, $reason, $now, 'manual_checkin', "Check-in thủ công: {$reason}");
        });
    }

    /** Giữ tương thích: check-in thủ công theo đúng mã nhân viên. */
    public function checkIn(User $kitchenUser, array $data, ?Carbon $now = null): MealRegistration
    {
        $now = $now ?? now();
        $meal = $this->searchManual($data['employee_code'], $kitchenUser, $now)
            ->first(fn (MealRegistration $meal) => $meal->user?->employee_code === trim($data['employee_code']));
        if (! $meal) {
            throw ValidationException::withMessages(['employee_code' => 'Không tìm thấy suất ăn hôm nay của mã nhân viên này.']);
        }

        return $this->checkinManual($meal->id, $kitchenUser, (string) ($data['reason'] ?? ''), $now);
    }

    /**
     * NS03–NS04: Bếp ghi đè No-show trong chính ngày ăn khi đã giao khay nhưng thiếu ghi nhận,
     * hoặc còn khay để giao ngay cho người đến muộn. Không cấp suất/QR mới; không ghi đè lần hai.
     */
    public function overrideNoShow(int $mealId, User $kitchenUser, string $reason, ?Carbon $now = null, string $overrideType = 'delivered_unrecorded'): MealRegistration
    {
        $this->assertKitchen($kitchenUser);
        $now = $now ?? now();
        $this->timeSync->syncTimeBasedStatuses($now);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Bắt buộc nhập lý do ghi đè No-show.']);
        }
        if (! array_key_exists($overrideType, MealCheckin::OVERRIDE_TYPES)) {
            throw ValidationException::withMessages(['override_type' => 'Loại ghi đè không hợp lệ.']);
        }

        return DB::transaction(function () use ($mealId, $kitchenUser, $reason, $now, $overrideType): MealRegistration {
            $meal = MealRegistration::query()->with('user')->whereKey($mealId)->lockForUpdate()->firstOrFail();
            if ($meal->status !== MealRegistration::STATUS_NO_SHOW) {
                throw ValidationException::withMessages(['meal' => 'Chỉ có thể ghi đè suất ở trạng thái No-show.']);
            }
            if (! $meal->serve_date->isSameDay($now)) {
                throw ValidationException::withMessages(['meal' => 'Chỉ được ghi đè No-show trong cùng ngày ăn.']);
            }
            if ($meal->shift !== 'lunch' || $meal->user?->status !== User::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['meal' => 'Suất ăn hoặc tài khoản không còn hợp lệ để xác nhận nhận muộn.']);
            }
            if ($now->lessThanOrEqualTo($this->settings->distributionEndAt($meal->serve_date))) {
                throw ValidationException::withMessages(['meal' => 'Vẫn trong giờ phát suất. Hãy dùng check-in thông thường.']);
            }
            if ($meal->checkin()->exists()) {
                throw ValidationException::withMessages(['meal' => 'Suất này đã có lần nhận hợp lệ hoặc đã được ghi đè; không ghi đè lần hai.']);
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
                'override_type' => $overrideType,
                'checked_by' => $kitchenUser->id,
                'checked_at' => $now,
            ]);

            $typeLabel = MealCheckin::OVERRIDE_TYPES[$overrideType];
            $this->auditLog->log(
                'meal_checkin',
                $meal->id,
                'override_no_show',
                $kitchenUser->id,
                "Ghi đè No-show ({$typeLabel}): {$reason}",
                ['status' => MealRegistration::STATUS_NO_SHOW, 'user_id' => $meal->user_id, 'serve_date' => $meal->serve_date->toDateString()],
                ['status' => MealRegistration::STATUS_CHECKED_IN, 'user_id' => $meal->user_id, 'serve_date' => $meal->serve_date->toDateString(), 'shift' => $meal->shift, 'override_type' => $overrideType],
            );
            $this->notifications->send($meal->user_id, 'meal_no_show_overridden', 'No-show đã được ghi đè',
                'Bếp đã xác nhận bạn nhận suất ngày '.$meal->serve_date->format('d/m/Y').' ('.$typeLabel.'). Trạng thái chuyển Đã check-in.', 'override_'.$meal->id);

            return $meal->fresh(['user.department', 'checkin']);
        });
    }

    protected function recordCheckin(MealRegistration $meal, User $kitchenUser, string $method, ?string $reason, Carbon $now, string $action, string $note): MealRegistration
    {
        $meal->update([
            'status' => MealRegistration::STATUS_CHECKED_IN,
            'qr_token' => null,
            'qr_expires_at' => null,
            'is_subsidized' => true,
        ]);

        MealCheckin::create([
            'meal_registration_id' => $meal->id,
            'method' => $method,
            'reason' => $reason,
            'is_override' => false,
            'checked_by' => $kitchenUser->id,
            'checked_at' => $now,
        ]);

        $this->auditLog->log(
            'meal_checkin',
            $meal->id,
            $action,
            $kitchenUser->id,
            $note,
            ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $meal->user_id, 'serve_date' => $meal->serve_date->toDateString()],
            ['status' => MealRegistration::STATUS_CHECKED_IN, 'user_id' => $meal->user_id, 'serve_date' => $meal->serve_date->toDateString(), 'shift' => $meal->shift, 'method' => $method],
        );

        return $meal->fresh(['user.department', 'checkin']);
    }

    /** Xác định suất từ mã QR và báo đúng lý do khi mã không còn hiệu lực (CI03). */
    protected function resolveQrMeal(string $qrToken, Carbon $now): MealRegistration
    {
        if ($qrToken === '') {
            throw ValidationException::withMessages(['qr_token' => 'Chưa có mã QR để kiểm tra.']);
        }
        $meal = MealRegistration::with(['user.department', 'checkin'])->where('qr_token', $qrToken)->first();

        if (! $meal) {
            $history = MealQrToken::query()->with('mealRegistration.checkin')->where('token', $qrToken)->first();
            if (! $history) {
                throw ValidationException::withMessages(['qr_token' => 'Mã QR không tồn tại trong hệ thống.']);
            }
            $historyMeal = $history->mealRegistration;
            $message = match ($history->invalidation_reason) {
                'used' => 'Mã đã được dùng để nhận suất lúc '.($historyMeal?->checkin?->checked_at?->format('H:i:s d/m/Y') ?? 'trước đó').'. Không phát thêm khay.',
                'replaced' => 'Mã đã bị thay thế do chủ suất yêu cầu cấp lại mã mới. Hãy dùng mã mới nhất.',
                'transferred' => 'Suất đã được nhượng cho người khác; mã cũ không còn hiệu lực.',
                'cancelled' => 'Suất ăn đã bị hủy; mã không còn hiệu lực.',
                'no_show' => 'Suất đã chuyển No-show do quá giờ phát; mã không còn hiệu lực.',
                default => 'Mã QR đã hết hiệu lực.',
            };
            if ($history->invalidation_reason === 'used' && $historyMeal?->status === MealRegistration::STATUS_CHECKED_IN && $historyMeal->checkin?->is_override) {
                $message = 'Suất đã được ghi nhận nhận khay (ghi đè No-show) lúc '.$historyMeal->checkin->checked_at->format('H:i:s d/m/Y').'.';
            }
            throw ValidationException::withMessages(['qr_token' => $message]);
        }

        if ($meal->status === MealRegistration::STATUS_CHECKED_IN) {
            $time = $meal->checkin?->checked_at?->format('H:i:s d/m/Y') ?? '';
            throw ValidationException::withMessages(['qr_token' => "Suất ăn đã được nhận lúc {$time}. Không phát thêm khay."]);
        }
        if ($meal->status !== MealRegistration::STATUS_REGISTERED) {
            throw ValidationException::withMessages(['qr_token' => 'Suất ăn đang ở trạng thái '.$meal->statusLabel().', không thể nhận.']);
        }
        if ($meal->serve_date->lt($now->copy()->startOfDay())) {
            throw ValidationException::withMessages(['qr_token' => 'Mã QR đã quá hạn (ngày ăn '.$meal->serve_date->format('d/m/Y').').']);
        }
        if ($meal->serve_date->gt($now->copy()->endOfDay())) {
            throw ValidationException::withMessages(['qr_token' => 'Mã QR dùng cho ngày '.$meal->serve_date->format('d/m/Y').', chưa đến ngày ăn.']);
        }
        if ($meal->user?->status !== User::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['qr_token' => 'Tài khoản chủ suất không còn hoạt động.']);
        }
        $this->assertWithinDistributionWindow($meal, $now);

        return $meal;
    }

    protected function assertKitchen(User $user): void
    {
        abort_unless($user->hasRole(User::ROLE_KITCHEN), 403, 'Chỉ tài khoản Bếp được thực hiện check-in và ghi đè No-show.');
    }

    protected function assertWithinDistributionWindow(MealRegistration $meal, Carbon $now): void
    {
        if ($meal->shift !== 'lunch' || ! $meal->serve_date->isSameDay($now) || $meal->user?->status !== User::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['meal' => 'Suất hoặc tài khoản không hợp lệ để nhận suất hôm nay.']);
        }
        $shiftStart = $this->settings->shiftStartAt($meal->serve_date);
        $windowEnd = $this->settings->distributionEndAt($meal->serve_date);

        if ($now->lt($shiftStart) || $now->gt($windowEnd)) {
            throw ValidationException::withMessages([
                'window' => "Ngoài khung giờ phát suất ({$shiftStart->format('H:i')} - {$windowEnd->format('H:i')}).",
            ]);
        }
    }
}
