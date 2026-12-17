<?php

namespace App\Services;

use App\Models\MealRegistration;
use App\Models\MealTransfer;
use App\Models\ServiceCalendar;
use App\Models\User;
use App\Models\Waitlist;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lịch phục vụ (TKH16, DK07, UC-2.3). Ngày chưa có cấu hình riêng dùng mặc định theo thứ:
 * Thứ Hai – Thứ Bảy phục vụ, Chủ nhật nghỉ (tham số closed_weekdays).
 */
class ServiceCalendarService
{
    public function __construct(
        protected SettingsService $settings,
        protected AuditLogService $auditLog,
        protected NotificationService $notifications,
    ) {}

    public function isOpen(Carbon|string $date): bool
    {
        $day = $date instanceof Carbon ? $date->copy()->startOfDay() : Carbon::parse($date)->startOfDay();
        $row = ServiceCalendar::query()->whereDate('date', $day->toDateString())->first();
        if ($row !== null) {
            return (bool) $row->is_open;
        }

        return $this->defaultOpen($day);
    }

    public function defaultOpen(Carbon $date): bool
    {
        return ! in_array($date->dayOfWeekIso, $this->settings->closedWeekdays($date->copy()->startOfDay()), true);
    }

    public function closedReason(Carbon|string $date): string
    {
        $day = $date instanceof Carbon ? $date : Carbon::parse($date);
        $note = ServiceCalendar::query()->whereDate('date', $day->toDateString())->value('note');

        return $note ?: ($day->isSunday() ? 'Chủ nhật' : 'Ngày nghỉ');
    }

    public function assertOpen(Carbon|string $date, string $field = 'serve_date'): void
    {
        if (! $this->isOpen($date)) {
            $day = $date instanceof Carbon ? $date : Carbon::parse($date);
            throw ValidationException::withMessages([$field => 'Ngày '.$day->format('d/m/Y').' bếp không phục vụ ('.$this->closedReason($day).').']);
        }
    }

    /** @return Collection<int, array{date: Carbon, open: bool, note: ?string, custom: bool, registered: int, planned: ?int}> */
    public function month(Carbon $month): Collection
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $rows = ServiceCalendar::query()->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())->get()
            ->keyBy(fn (ServiceCalendar $row) => $row->date->toDateString());
        $counts = MealRegistration::query()
            ->whereDate('serve_date', '>=', $start->toDateString())->whereDate('serve_date', '<=', $end->toDateString())
            ->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN, MealRegistration::STATUS_NO_SHOW])
            ->selectRaw('serve_date, COUNT(*) as total')->groupBy('serve_date')->pluck('total', 'serve_date')
            ->mapWithKeys(fn ($total, $date) => [Carbon::parse($date)->toDateString() => (int) $total]);

        return collect(CarbonPeriod::create($start, $end))->map(function (Carbon $date) use ($rows, $counts): array {
            $key = $date->toDateString();
            $row = $rows->get($key);

            return [
                'date' => $date->copy(),
                'open' => $this->isOpen($date),
                'note' => $row?->note,
                'custom' => $row !== null && ($row->note !== null || ! $row->is_open || $this->defaultOpen($date) !== (bool) $row->is_open),
                'registered' => $counts[$key] ?? 0,
                'planned' => $row?->planned_meal_count,
            ];
        });
    }

    /** Số suất "Đã đăng ký" sẽ bị hủy nếu đóng các ngày này. */
    public function affectedMeals(array $dates): int
    {
        return MealRegistration::query()
            ->where(function ($query) use ($dates): void {
                foreach ($dates as $date) {
                    $query->orWhereDate('serve_date', $date);
                }
            })
            ->where('status', MealRegistration::STATUS_REGISTERED)->count();
    }

    /**
     * Áp dụng trạng thái cho danh sách ngày chưa diễn ra.
     *
     * @param  array<int, string>  $dates
     * @return array{changed: int, cancelled: int}
     */
    public function apply(User $actor, array $dates, bool $open, ?string $note, ?Carbon $now = null): array
    {
        $now = $now ?? now();
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;
        $dates = collect($dates)->map(fn ($date) => Carbon::parse($date)->toDateString())->unique()->sort()->values();
        if ($dates->isEmpty()) {
            throw ValidationException::withMessages(['date_from' => 'Chưa chọn ngày cần cấu hình.']);
        }
        foreach ($dates as $date) {
            $day = Carbon::parse($date);
            if ($day->lt($now->copy()->startOfDay()) || ($day->isSameDay($now) && $now->gte($this->settings->shiftStartAt($day)))) {
                throw ValidationException::withMessages(['date_from' => 'Không thể thay đổi lịch của ngày '.$day->format('d/m/Y').' vì ngày/ca đã diễn ra.']);
            }
        }
        if (! $open && $this->affectedMeals($dates->all()) > 0 && $note === null) {
            throw ValidationException::withMessages(['note' => 'Ngày chuyển sang Không phục vụ đã có suất đăng ký, bắt buộc nhập lý do.']);
        }

        return DB::transaction(function () use ($actor, $dates, $open, $note, $now): array {
            $changed = 0;
            $cancelled = 0;
            foreach ($dates as $date) {
                $day = Carbon::parse($date);
                $row = ServiceCalendar::query()->whereDate('date', $date)->lockForUpdate()->first();
                $before = ['is_open' => $this->isOpen($day), 'note' => $row?->note];
                if ($row) {
                    $row->update(['is_open' => $open, 'note' => $note]);
                } else {
                    ServiceCalendar::query()->create(['date' => $date, 'is_open' => $open, 'note' => $note]);
                }
                if ($before['is_open'] !== $open || $before['note'] !== $note) {
                    $changed++;
                    $this->auditLog->log('service_calendar', $row?->id, 'update_service_day', $actor->id,
                        'Cấu hình ngày '.$day->format('d/m/Y').': '.($open ? 'Phục vụ' : 'Không phục vụ').($note ? " ({$note})" : ''),
                        $before + ['date' => $date], ['is_open' => $open, 'note' => $note, 'date' => $date]);
                }
                if (! $open) {
                    $cancelled += $this->closeDay($actor, $day, $note ?? 'Bếp không phục vụ', $now);
                }
            }

            return ['changed' => $changed, 'cancelled' => $cancelled];
        });
    }

    /** Đóng đăng ký, hủy suất chưa nhận và các yêu cầu liên quan; giữ số đã chốt và lịch sử. */
    protected function closeDay(User $actor, Carbon $day, string $reason, Carbon $now): int
    {
        $countClosed = ServiceCalendar::query()->whereDate('date', $day->toDateString())->value('meal_count_closed_at') !== null;
        $meals = MealRegistration::query()->whereDate('serve_date', $day->toDateString())
            ->where('status', MealRegistration::STATUS_REGISTERED)->lockForUpdate()->get();
        foreach ($meals as $meal) {
            $meal->update(['status' => MealRegistration::STATUS_CANCELLED, 'qr_token' => null, 'qr_expires_at' => null, 'cancelled_at' => $now]);
            $this->auditLog->log('meal_registration', $meal->id, $countClosed ? 'cancel_after_meal_count_close' : 'cancel_by_service_calendar', $actor->id,
                'Hủy suất do ngày '.$day->format('d/m/Y').' chuyển sang Không phục vụ: '.$reason,
                ['status' => MealRegistration::STATUS_REGISTERED, 'user_id' => $meal->user_id, 'serve_date' => $day->toDateString()],
                ['status' => MealRegistration::STATUS_CANCELLED, 'user_id' => $meal->user_id, 'serve_date' => $day->toDateString(), 'shift' => 'lunch']);
            $this->notifications->send($meal->user_id, 'meal_cancelled_service_closed', 'Suất ăn đã được hủy',
                'Ngày '.$day->format('d/m/Y').' bếp không phục vụ ('.$reason.'). Suất ăn của bạn đã được hủy, không tính phạt.', 'service_closed_meal_'.$meal->id);
        }

        $transfers = MealTransfer::query()->whereIn('status', [MealTransfer::STATUS_WAITING, MealTransfer::STATUS_PENDING_ACCEPT])
            ->whereHas('mealRegistration', fn ($query) => $query->whereDate('serve_date', $day->toDateString()))->lockForUpdate()->get();
        foreach ($transfers as $transfer) {
            $transfer->update(['status' => MealTransfer::STATUS_CANCELLED, 'responded_at' => $now]);
            foreach (array_filter([$transfer->from_user_id, $transfer->to_user_id]) as $userId) {
                $this->notifications->send($userId, 'transfer_cancelled_service_closed', 'Yêu cầu nhượng suất đã đóng',
                    'Ngày '.$day->format('d/m/Y').' bếp không phục vụ nên yêu cầu nhượng suất đã đóng.', 'service_closed_transfer_'.$transfer->id);
            }
        }

        $waitlists = Waitlist::query()->whereDate('serve_date', $day->toDateString())->where('status', Waitlist::STATUS_WAITING)->lockForUpdate()->get();
        foreach ($waitlists as $entry) {
            $entry->update(['status' => Waitlist::STATUS_CANCELLED]);
            $this->notifications->send($entry->user_id, 'waitlist_cancelled_service_closed', 'Danh sách chờ đã đóng',
                'Ngày '.$day->format('d/m/Y').' bếp không phục vụ nên mục chờ của bạn đã đóng.', 'service_closed_waitlist_'.$entry->id);
        }

        return $meals->count();
    }

    /**
     * Thiết lập nhanh theo thứ trong tuần cho một khoảng ngày (A2).
     *
     * @param  array<int, int>  $openWeekdays
     */
    public function applyWeeklyPattern(User $actor, string $from, string $to, array $openWeekdays, ?string $note): array
    {
        $result = ['changed' => 0, 'cancelled' => 0];
        $openDates = [];
        $closedDates = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            if (in_array($day->dayOfWeekIso, $openWeekdays, true)) {
                $openDates[] = $day->toDateString();
            } else {
                $closedDates[] = $day->toDateString();
            }
        }
        foreach ([[true, $openDates], [false, $closedDates]] as [$open, $dates]) {
            if ($dates !== []) {
                $partial = $this->apply($actor, $dates, $open, $open ? null : $note);
                $result['changed'] += $partial['changed'];
                $result['cancelled'] += $partial['cancelled'];
            }
        }

        return $result;
    }
}
