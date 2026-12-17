<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\SystemSettingChange;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Quản lý tập trung tham số nghiệp vụ (TKH17, UC-2.4, NFR10).
 * Giá trị được đọc theo thời điểm hiệu lực: tham số gắn với ngày ăn áp dụng từ ngày hiệu lực,
 * tham số còn lại áp dụng ngay khi lưu.
 */
class SettingsService
{
    /** @var array<string, array{group: string, label: string, type: string, default: string, min?: int, max?: int, unit?: string, date_bound?: bool, help?: string}> */
    public const DEFINITIONS = [
        'cutoff_time' => ['group' => 'registration', 'label' => 'Hạn đăng ký và chốt số suất trong ngày D', 'type' => 'time', 'default' => '08:00', 'date_bound' => true, 'help' => 'Đăng ký mở từ 00:00 ngày D−7 đến hết giờ này của ngày D; sau giờ này lưu số suất chốt nấu.'],
        'registration_open_days' => ['group' => 'registration', 'label' => 'Số ngày mở đăng ký trước ngày ăn', 'type' => 'int', 'default' => '7', 'min' => 1, 'max' => 30, 'unit' => 'ngày'],
        'transfer_close_minutes' => ['group' => 'registration', 'label' => 'Đóng tạo yêu cầu nhượng trước giờ bắt đầu ca', 'type' => 'int', 'default' => '15', 'min' => 0, 'max' => 180, 'unit' => 'phút', 'date_bound' => true, 'help' => 'Lời mời nhượng, nhượng công khai và danh sách chờ đóng tại giờ bắt đầu ca T. Hạn hủy suất là trước 00:00 ngày D.'],
        'lunch_shift_start' => ['group' => 'shift', 'label' => 'Giờ bắt đầu ca trưa (T)', 'type' => 'time', 'default' => '11:30', 'date_bound' => true],
        'distribution_minutes' => ['group' => 'shift', 'label' => 'Thời gian phát suất (check-in đến hết T + phút)', 'type' => 'int', 'default' => '60', 'min' => 10, 'max' => 240, 'unit' => 'phút', 'date_bound' => true, 'help' => 'Suất chưa nhận sau T + thời gian phát được chuyển No-show.'],
        'closed_weekdays' => ['group' => 'shift', 'label' => 'Thứ mặc định không phục vụ (1 = Thứ Hai … 7 = Chủ nhật)', 'type' => 'weekdays', 'default' => '7', 'help' => 'Ngày không có cấu hình riêng trên lịch phục vụ dùng giá trị này.'],
        'feedback_window_hours' => ['group' => 'feedback', 'label' => 'Thời hạn gửi phản hồi sau check-in', 'type' => 'int', 'default' => '48', 'min' => 1, 'max' => 168, 'unit' => 'giờ'],
        'feedback_escalate_working_days' => ['group' => 'feedback', 'label' => 'Tự chuyển Admin sau (ngày làm việc)', 'type' => 'int', 'default' => '2', 'min' => 1, 'max' => 10, 'unit' => 'ngày làm việc'],
        'feedback_sla_working_days' => ['group' => 'feedback', 'label' => 'Tổng hạn xử lý phản hồi (ngày làm việc)', 'type' => 'int', 'default' => '3', 'min' => 1, 'max' => 15, 'unit' => 'ngày làm việc'],
        'corporate_email_domain' => ['group' => 'security', 'label' => 'Đuôi email doanh nghiệp', 'type' => 'domain', 'default' => 'cpc1hn.com.vn'],
        'initial_password_hours' => ['group' => 'security', 'label' => 'Thời hạn mật khẩu ban đầu', 'type' => 'int', 'default' => '24', 'min' => 1, 'max' => 168, 'unit' => 'giờ'],
        'otp_ttl_minutes' => ['group' => 'security', 'label' => 'Thời hạn mã OTP', 'type' => 'int', 'default' => '2', 'min' => 1, 'max' => 15, 'unit' => 'phút'],
        'otp_max_attempts' => ['group' => 'security', 'label' => 'Số lần nhập sai OTP liên tiếp tối đa', 'type' => 'int', 'default' => '3', 'min' => 1, 'max' => 10, 'unit' => 'lần'],
        'otp_lock_minutes' => ['group' => 'security', 'label' => 'Thời gian tạm khóa xác minh OTP', 'type' => 'int', 'default' => '15', 'min' => 1, 'max' => 120, 'unit' => 'phút'],
        'otp_max_sends' => ['group' => 'security', 'label' => 'Số lần gửi OTP tối đa trong cửa sổ', 'type' => 'int', 'default' => '5', 'min' => 1, 'max' => 20, 'unit' => 'lần'],
        'otp_send_window_minutes' => ['group' => 'security', 'label' => 'Cửa sổ giới hạn gửi OTP', 'type' => 'int', 'default' => '15', 'min' => 1, 'max' => 120, 'unit' => 'phút'],
        'otp_send_cooldown_seconds' => ['group' => 'security', 'label' => 'Khoảng cách tối thiểu giữa hai lần gửi OTP', 'type' => 'int', 'default' => '60', 'min' => 10, 'max' => 600, 'unit' => 'giây'],
        'reset_grant_minutes' => ['group' => 'security', 'label' => 'Thời hạn quyền đặt lại mật khẩu sau khi xác minh OTP', 'type' => 'int', 'default' => '3', 'min' => 1, 'max' => 30, 'unit' => 'phút'],
        'password_change_max_attempts' => ['group' => 'security', 'label' => 'Số lần sai mật khẩu hiện tại khi đổi mật khẩu', 'type' => 'int', 'default' => '3', 'min' => 1, 'max' => 10, 'unit' => 'lần'],
    ];

    public const GROUPS = [
        'registration' => 'Đăng ký, hủy & nhượng suất',
        'shift' => 'Ca trưa, lịch & check-in',
        'feedback' => 'Phản hồi',
        'security' => 'Tài khoản & bảo mật',
    ];

    /** @var array<string, string|null> */
    private array $cache = [];

    public function get(string $key, ?Carbon $at = null): string
    {
        $definition = self::DEFINITIONS[$key] ?? null;
        $default = $definition['default'] ?? '';
        $at = $at ?? now();
        $cacheKey = $key.'@'.$at->format('Y-m-d H:i:s');
        if (array_key_exists($cacheKey, $this->cache)) {
            return $this->cache[$cacheKey] ?? $default;
        }

        $value = null;
        if (Schema::hasTable('system_setting_changes')) {
            $value = SystemSettingChange::query()
                ->where('setting_key', $key)
                ->where('effective_from', '<=', $at)
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->value('new_value');
        }
        $value ??= SystemSetting::query()->where('setting_key', $key)->value('setting_value');
        $this->cache[$cacheKey] = $value;

        return $value ?? $default;
    }

    public function int(string $key, ?Carbon $at = null): int
    {
        return (int) $this->get($key, $at);
    }

    /** Giá trị tham số gắn với ngày ăn: đọc tại 00:00 của ngày ăn. */
    public function forServeDate(string $key, Carbon $serveDate): string
    {
        return $this->get($key, $serveDate->copy()->startOfDay());
    }

    public function cutoffAt(Carbon $serveDate): Carbon
    {
        return Carbon::parse($serveDate->toDateString().' '.$this->forServeDate('cutoff_time', $serveDate));
    }

    public function shiftStartAt(Carbon $serveDate): Carbon
    {
        return Carbon::parse($serveDate->toDateString().' '.$this->forServeDate('lunch_shift_start', $serveDate));
    }

    public function distributionEndAt(Carbon $serveDate): Carbon
    {
        return $this->shiftStartAt($serveDate)->addMinutes((int) $this->forServeDate('distribution_minutes', $serveDate));
    }

    public function transferCloseAt(Carbon $serveDate): Carbon
    {
        return $this->shiftStartAt($serveDate)->subMinutes((int) $this->forServeDate('transfer_close_minutes', $serveDate));
    }

    /** @return array<int, int> */
    public function closedWeekdays(?Carbon $at = null): array
    {
        return collect(explode(',', $this->get('closed_weekdays', $at)))
            ->map(fn (string $day): int => (int) trim($day))
            ->filter(fn (int $day): bool => $day >= 1 && $day <= 7)
            ->unique()->values()->all();
    }

    /** Thay đổi đang lên lịch, chưa đến thời điểm hiệu lực. */
    public function pendingChanges()
    {
        return SystemSettingChange::query()->with('changer')
            ->where('effective_from', '>', now())
            ->orderBy('effective_from')->get();
    }

    public function history(int $limit = 30)
    {
        return SystemSettingChange::query()->with('changer')->latest('created_at')->latest('id')->limit($limit)->get();
    }

    /**
     * Kiểm tra và lưu bộ tham số. Trả về danh sách thay đổi đã ghi.
     *
     * @param  array<string, string>  $values
     * @return array<int, array{key: string, old: string, new: string, effective_from: Carbon}>
     */
    public function save(User $actor, array $values, ?string $effectiveDate, ?string $reason, AuditLogService $auditLog): array
    {
        $now = now();
        $errors = [];
        $normalized = [];
        foreach ($values as $key => $raw) {
            if (! isset(self::DEFINITIONS[$key])) {
                continue;
            }
            $definition = self::DEFINITIONS[$key];
            $value = trim((string) $raw);
            if ($value === '') {
                $errors["settings.$key"] = 'Không được bỏ trống '.mb_strtolower($definition['label']).'.';

                continue;
            }
            $error = $this->validateValue($definition, $value);
            if ($error !== null) {
                $errors["settings.$key"] = $error;

                continue;
            }
            $normalized[$key] = $this->normalizeValue($definition, $value);
        }

        $effectiveDay = $effectiveDate ? Carbon::parse($effectiveDate)->startOfDay() : null;
        $hasDateBoundChange = collect($normalized)->keys()->contains(fn (string $key): bool => ($this->get($key) !== $normalized[$key]) && (self::DEFINITIONS[$key]['date_bound'] ?? false));
        if ($hasDateBoundChange) {
            if (! $effectiveDay) {
                $errors['effective_date'] = 'Tham số gắn với ngày ăn cần chọn ngày bắt đầu hiệu lực.';
            } elseif ($effectiveDay->lte(today())) {
                $errors['effective_date'] = 'Tham số gắn với ngày ăn chỉ áp dụng từ ngày mai trở đi để không làm sai dữ liệu trong ngày.';
            }
        }

        // Ràng buộc giữa các mốc (E2): dùng giá trị mới nếu có, nếu không dùng giá trị đang áp dụng tại ngày hiệu lực.
        $at = $effectiveDay ?? $now;
        $merged = fn (string $key): string => $normalized[$key] ?? $this->get($key, $at);
        $cutoff = $this->minutesOfDay($merged('cutoff_time'));
        $shiftStart = $this->minutesOfDay($merged('lunch_shift_start'));
        $distribution = (int) $merged('distribution_minutes');
        $transferClose = (int) $merged('transfer_close_minutes');
        if ($cutoff >= $shiftStart) {
            $errors['settings.cutoff_time'] = 'Hạn đăng ký/chốt số suất phải sớm hơn giờ bắt đầu ca trưa.';
        } elseif ($shiftStart - $transferClose <= $cutoff) {
            $errors['settings.transfer_close_minutes'] = 'Mốc đóng nhượng suất (T − '.$transferClose.' phút) phải muộn hơn hạn chốt '.$merged('cutoff_time').'.';
        }
        if ($shiftStart + $distribution >= 24 * 60) {
            $errors['settings.distribution_minutes'] = 'Giờ kết thúc phát suất phải nằm trong cùng ngày.';
        }
        if ((int) $merged('feedback_escalate_working_days') >= (int) $merged('feedback_sla_working_days')) {
            $errors['settings.feedback_escalate_working_days'] = 'Mốc tự chuyển Admin phải sớm hơn tổng hạn xử lý phản hồi.';
        }
        if (count($this->closedWeekdaysFrom($merged('closed_weekdays'))) >= 7) {
            $errors['settings.closed_weekdays'] = 'Phải có ít nhất một ngày phục vụ trong tuần.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($actor, $normalized, $effectiveDay, $reason, $now, $auditLog): array {
            $changes = [];
            foreach ($normalized as $key => $value) {
                $definition = self::DEFINITIONS[$key];
                $current = $this->get($key, ($definition['date_bound'] ?? false) && $effectiveDay ? $effectiveDay : $now);
                if ($current === $value) {
                    continue;
                }
                $effectiveFrom = ($definition['date_bound'] ?? false) && $effectiveDay ? $effectiveDay->copy() : $now->copy();
                SystemSettingChange::create([
                    'setting_key' => $key,
                    'old_value' => $current,
                    'new_value' => $value,
                    'effective_from' => $effectiveFrom,
                    'reason' => $reason,
                    'changed_by' => $actor->id,
                    'created_at' => $now,
                ]);
                if ($effectiveFrom->lte($now)) {
                    SystemSetting::query()->updateOrCreate(['setting_key' => $key], ['setting_value' => $value, 'description' => $definition['label']]);
                }
                $auditLog->log('system_setting', null, 'update_setting', $actor->id,
                    "Cập nhật tham số {$key} hiệu lực từ ".$effectiveFrom->format('d/m/Y H:i').($reason ? ": {$reason}" : ''),
                    ['key' => $key, 'value' => $current], ['key' => $key, 'value' => $value, 'effective_from' => $effectiveFrom->toDateTimeString()]);
                $changes[] = ['key' => $key, 'old' => $current, 'new' => $value, 'effective_from' => $effectiveFrom];
            }
            $this->cache = [];

            return $changes;
        });
    }

    /** @param array{type: string, min?: int, max?: int} $definition */
    private function validateValue(array $definition, string $value): ?string
    {
        return match ($definition['type']) {
            'time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? null : 'Giờ phải theo định dạng HH:MM (24 giờ).',
            'int' => preg_match('/^\d+$/', $value) !== 1
                ? 'Giá trị phải là số nguyên dương.'
                : (((int) $value < ($definition['min'] ?? 1) || (int) $value > ($definition['max'] ?? PHP_INT_MAX))
                    ? 'Giá trị phải trong khoảng '.($definition['min'] ?? 1).'–'.($definition['max'] ?? PHP_INT_MAX).'.'
                    : null),
            'domain' => preg_match('/^(?=.{3,120}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', ltrim($value, '@')) === 1 ? null : 'Đuôi email doanh nghiệp không hợp lệ (ví dụ: cpc1hn.com.vn).',
            'weekdays' => preg_match('/^\s*[1-7](\s*,\s*[1-7])*\s*$/', $value) === 1 ? null : 'Nhập các số 1–7, cách nhau bằng dấu phẩy.',
            default => null,
        };
    }

    private function normalizeValue(array $definition, string $value): string
    {
        return match ($definition['type']) {
            'int' => (string) (int) $value,
            'domain' => strtolower(ltrim($value, '@')),
            'weekdays' => implode(',', $this->closedWeekdaysFrom($value)),
            default => $value,
        };
    }

    /** @return array<int, int> */
    private function closedWeekdaysFrom(string $value): array
    {
        return collect(explode(',', $value))->map(fn ($day) => (int) trim($day))
            ->filter(fn (int $day): bool => $day >= 1 && $day <= 7)->unique()->sort()->values()->all();
    }

    private function minutesOfDay(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time) + [0, 0]);

        return $hour * 60 + $minute;
    }
}
