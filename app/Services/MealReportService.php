<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Feedback;
use App\Models\MealCheckin;
use App\Models\MealRegistration;
use App\Models\MealTransfer;
use App\Models\Menu;
use App\Models\MenuPublication;
use App\Models\ServiceCalendar;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Báo cáo và thống kê (TKE01–TKE08). Định nghĩa chỉ số:
 * - Tạm tính: đến hết hạn chốt ngày D, số suất đang Đã đăng ký.
 * - Số chốt = đang chờ nhận + đã nhận + No-show hiện tại + hủy sau chốt (không giảm do nhượng/hủy sau chốt/ghi đè).
 *   Chỉ tính các ngày ĐÃ qua giờ chốt; suất của ngày chưa chốt nằm ở Tạm tính, không cộng vào số chốt.
 * - Nhượng suất và lượt ghi đè được thống kê riêng, không cộng thêm suất.
 */
class MealReportService
{
    /** @var array<string, Carbon> */
    private array $cutoffs = [];

    public function __construct(protected SettingsService $settings) {}

    public function cutoffFor(Carbon $day): Carbon
    {
        return $this->cutoffs[$day->toDateString()] ??= $this->settings->cutoffAt($day->copy()->startOfDay());
    }

    public function isCancelledAfterCutoff(MealRegistration $meal): bool
    {
        return $meal->status === MealRegistration::STATUS_CANCELLED
            && $meal->cancelled_at !== null
            && $meal->cancelled_at->greaterThan($this->cutoffFor($meal->serve_date));
    }

    public function lockedCountFormula(Carbon $day, ?Carbon $cutoff = null): int
    {
        $cutoff ??= $this->cutoffFor($day);
        $base = MealRegistration::query()->whereDate('serve_date', $day->toDateString())->where('shift', 'lunch');

        return (clone $base)->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN, MealRegistration::STATUS_NO_SHOW])->count()
            + (clone $base)->where('status', MealRegistration::STATUS_CANCELLED)->where('cancelled_at', '>', $cutoff)->count();
    }

    /** Số liệu một ngày cho màn hình Bếp/Admin (TKE01, TKE05, TKE07). */
    public function dayStats(Carbon $day, ?Carbon $now = null): array
    {
        $now ??= now();
        $day = $day->copy()->startOfDay();
        $cutoff = $this->cutoffFor($day);
        $meals = MealRegistration::query()->whereDate('serve_date', $day->toDateString())->where('shift', 'lunch')->get();
        $calendar = ServiceCalendar::query()->whereDate('date', $day->toDateString())->first();
        $isLocked = $now->greaterThan($cutoff);
        $cancelledAfter = $meals->filter(fn (MealRegistration $meal): bool => $this->isCancelledAfterCutoff($meal))->count();
        $cancelled = $meals->where('status', MealRegistration::STATUS_CANCELLED)->count();
        $pending = $meals->where('status', MealRegistration::STATUS_REGISTERED)->count();
        $checkedIn = $meals->where('status', MealRegistration::STATUS_CHECKED_IN)->count();
        $noShow = $meals->where('status', MealRegistration::STATUS_NO_SHOW)->count();

        return [
            'date' => $day,
            'is_open' => app(ServiceCalendarService::class)->isOpen($day),
            'closed_reason' => app(ServiceCalendarService::class)->closedReason($day),
            'cutoff_at' => $cutoff,
            'is_locked' => $isLocked,
            'provisional' => $pending + $checkedIn + $noShow,
            'locked_count' => $isLocked ? ($calendar?->planned_meal_count ?? $this->lockedCountFormula($day, $cutoff)) : null,
            'locked_saved_at' => $calendar?->meal_count_closed_at,
            'pending' => $pending,
            'checked_in' => $checkedIn,
            'no_show' => $noShow,
            'cancelled_before' => $cancelled - $cancelledAfter,
            'cancelled_after' => $cancelledAfter,
            'transfers' => MealTransfer::query()->where('status', MealTransfer::STATUS_COMPLETED)
                ->whereHas('mealRegistration', fn (Builder $q) => $q->whereDate('serve_date', $day->toDateString()))->count(),
            'overrides' => MealCheckin::query()->where('is_override', true)
                ->whereHas('mealRegistration', fn (Builder $q) => $q->whereDate('serve_date', $day->toDateString()))->count(),
            'updated_at' => $now->copy(),
        ];
    }

    /** @param array{period?: string, date?: string, from?: string, to?: string, department_id?: ?int, employee_code?: ?string} $filters */
    public function summary(array $filters, bool $includeMenuReport = true): array
    {
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        [$start, $end, $period, $periodLabel] = $this->dateRange($filters);

        $meals = MealRegistration::query()
            ->with(['user.department'])
            ->whereDate('serve_date', '>=', $start->toDateString())->whereDate('serve_date', '<=', $end->toDateString())
            ->whereHas('user', function (Builder $query) use ($filters): void {
                if (! empty($filters['department_id'])) {
                    $query->where('department_id', $filters['department_id']);
                }
                if (! empty($filters['employee_code'])) {
                    $query->where('employee_code', trim($filters['employee_code']));
                }
            })
            ->orderBy('serve_date')
            ->get();

        $overrideMealIds = MealCheckin::query()->where('is_override', true)->whereIn('meal_registration_id', $meals->pluck('id'))->pluck('meal_registration_id')->flip();

        $rows = $meals->groupBy('user_id')->map(function (Collection $userMeals) use ($overrideMealIds): array {
            $user = $userMeals->first()->user;
            $counts = $this->countStatuses($userMeals, $overrideMealIds);

            return [
                'name' => $user?->full_name ?: $user?->email,
                'employee_id' => $user?->employee_code,
                'department' => $user?->department?->name,
                'registered' => $counts['locked_total'],
                'provisional' => $counts['provisional'],
                'checked_in' => $counts['checked_in'],
                'no_show' => $counts['no_show'],
                'cancelled' => $counts['cancelled'],
                'cancelled_before' => $counts['cancelled_before'],
                'transferred' => $counts['transferred'],
                'cancelled_after_count' => $counts['cancelled_after'],
                'overrides' => $counts['overrides'],
            ];
        })->sortBy('name')->values();

        $totals = $this->countStatuses($meals, $overrideMealIds);
        $timeline = $this->timeline($meals, $start, $end, $period, $overrideMealIds);

        return [
            'departments' => Department::query()->orderBy('name')->get(),
            'period' => $period,
            'periodLabel' => $periodLabel,
            'startDate' => $start->toDateString(),
            'endDate' => $end->toDateString(),
            'filters' => [
                'department_id' => $filters['department_id'] ?? '',
                'employee_code' => $filters['employee_code'] ?? '',
                'period' => $period,
                'date' => $filters['date'] ?? now()->toDateString(),
                'from' => $filters['from'] ?? $start->toDateString(),
                'to' => $filters['to'] ?? $end->toDateString(),
            ],
            'rows' => $rows,
            'totals' => $totals,
            'timeline' => $timeline,
            'cancelledAfterCount' => $totals['cancelled_after'],
            'feedbackStats' => $this->feedbackStats($start, $end, $filters),
            'menuStats' => $includeMenuReport ? $this->menuStats($start, $end) : null,
            'updatedAt' => now(),
        ];
    }

    /** TKE03: phản hồi theo trạng thái, tuần/tháng, thời gian xử lý trung bình, quá hạn. */
    public function feedbackStats(Carbon $start, Carbon $end, array $filters = []): array
    {
        $feedbacks = Feedback::query()
            ->whereBetween('created_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
            ->whereHas('user', function (Builder $query) use ($filters): void {
                if (! empty($filters['department_id'])) {
                    $query->where('department_id', $filters['department_id']);
                }
                if (! empty($filters['employee_code'])) {
                    $query->where('employee_code', trim($filters['employee_code']));
                }
            })->get();
        $resolved = $feedbacks->where('status', Feedback::STATUS_RESOLVED)->filter(fn (Feedback $f) => $f->replied_at !== null);
        $avgHours = $resolved->isEmpty() ? null : round($resolved->avg(fn (Feedback $f) => $f->created_at->diffInMinutes($f->replied_at) / 60), 1);
        $bucketByMonth = $start->diffInDays($end) > 62;

        return [
            'total' => $feedbacks->count(),
            'by_status' => collect(Feedback::STATUS_LABELS)->map(fn ($label, $status) => ['label' => $label, 'count' => $feedbacks->where('status', $status)->count()])->values(),
            'overdue' => $feedbacks->filter(fn (Feedback $f) => $f->overdue_at !== null)->count(),
            'overdue_open' => $feedbacks->filter(fn (Feedback $f) => $f->overdue_at !== null && $f->status !== Feedback::STATUS_RESOLVED)->count(),
            'avg_hours' => $avgHours,
            'buckets' => $feedbacks->groupBy(fn (Feedback $f) => $bucketByMonth ? $f->created_at->format('m/Y') : 'Tuần '.$f->created_at->isoWeek.'/'.$f->created_at->isoWeekYear)
                ->map(fn (Collection $items, string $label) => [
                    'label' => $label,
                    'total' => $items->count(),
                    'resolved' => $items->where('status', Feedback::STATUS_RESOLVED)->count(),
                    'overdue' => $items->filter(fn (Feedback $f) => $f->overdue_at !== null)->count(),
                ])->values(),
            'bucket_label' => $bucketByMonth ? 'Tháng' : 'Tuần',
        ];
    }

    /** TKE04: số ngày gửi trễ, duyệt quá hạn (hết hạn duyệt), áp dụng dự phòng; nguồn thực đơn. */
    public function menuStats(Carbon $start, Carbon $end): array
    {
        $menus = Menu::query()->whereDate('serve_date', '>=', $start->toDateString())->whereDate('serve_date', '<=', $end->toDateString())->orderBy('serve_date')->get();
        $publications = MenuPublication::query()->with('sourceMenu')->whereDate('serve_date', '>=', $start->toDateString())->whereDate('serve_date', '<=', $end->toDateString())->orderBy('serve_date')->get();
        $lateWeeks = $menus->where('is_late_submit', true)->groupBy(fn (Menu $menu) => $menu->serve_date->copy()->startOfWeek()->toDateString())->count();

        return [
            'late_submit_days' => $menus->where('is_late_submit', true)->count(),
            'late_submit_weeks' => $lateWeeks,
            'expired_days' => $menus->where('status', Menu::STATUS_EXPIRED)->count(),
            'fallback_days' => $publications->where('source_type', 'fallback')->count(),
            'rows' => $publications->map(fn (MenuPublication $publication) => [
                'date' => $publication->serve_date,
                'source' => $publication->source_type === 'fallback' ? 'Dự phòng' : 'Đã duyệt',
                'source_date' => $publication->sourceMenu?->serve_date,
                'dishes' => $publication->dishes_snapshot,
            ]),
            'problem_menus' => $menus->filter(fn (Menu $menu) => $menu->is_late_submit || $menu->status === Menu::STATUS_EXPIRED)->values(),
        ];
    }

    /** @return array{Carbon, Carbon, string, string} */
    private function dateRange(array $filters): array
    {
        $period = $filters['period'] ?? 'monthly';
        $referenceDate = Carbon::parse($filters['date'] ?? now()->toDateString());

        if ($period === 'custom') {
            $start = Carbon::parse($filters['from']);
            $end = Carbon::parse($filters['to']);

            return [$start->startOfDay(), $end->endOfDay(), $period, 'Từ '.$start->format('d/m/Y').' đến '.$end->format('d/m/Y')];
        }

        [$start, $end, $label] = match ($period) {
            'daily' => [$referenceDate->copy()->startOfDay(), $referenceDate->copy()->endOfDay(), $referenceDate->format('d/m/Y')],
            'weekly' => [$referenceDate->copy()->startOfWeek(Carbon::MONDAY), $referenceDate->copy()->endOfWeek(Carbon::SUNDAY), 'Tuần '.$referenceDate->isoWeek.' / '.$referenceDate->isoWeekYear],
            'quarterly' => [$referenceDate->copy()->startOfQuarter(), $referenceDate->copy()->endOfQuarter(), 'Quý '.$referenceDate->quarter.' / '.$referenceDate->year],
            'yearly' => [$referenceDate->copy()->startOfYear(), $referenceDate->copy()->endOfYear(), 'Năm '.$referenceDate->year],
            default => [$referenceDate->copy()->startOfMonth(), $referenceDate->copy()->endOfMonth(), $referenceDate->translatedFormat('m/Y')],
        };

        return [$start, $end, $period, $label];
    }

    private function countStatuses(Collection $meals, Collection $overrideMealIds, ?Carbon $now = null): array
    {
        $now ??= now();
        $activeStatuses = [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN, MealRegistration::STATUS_NO_SHOW];
        $isLockedDay = fn (MealRegistration $meal): bool => $now->greaterThan($this->cutoffFor($meal->serve_date));
        $lockedMeals = $meals->filter($isLockedDay);
        $openMeals = $meals->reject($isLockedDay);
        $cancelledAfter = $meals->filter(fn (MealRegistration $meal): bool => $this->isCancelledAfterCutoff($meal))->count();
        $cancelled = $meals->where('status', MealRegistration::STATUS_CANCELLED)->count();
        $active = $meals->whereIn('status', $activeStatuses)->count();

        return [
            'registered' => $active,
            // Số chốt chỉ gồm các ngày đã chốt; ngày chưa chốt tính vào Tạm tính.
            'locked_total' => $lockedMeals->whereIn('status', $activeStatuses)->count() + $cancelledAfter,
            'provisional' => $openMeals->where('status', MealRegistration::STATUS_REGISTERED)->count(),
            'locked_days' => $lockedMeals->pluck('serve_date')->map(fn ($date) => $date->toDateString())->unique()->count(),
            'open_days' => $openMeals->pluck('serve_date')->map(fn ($date) => $date->toDateString())->unique()->count(),
            'pending' => $meals->where('status', MealRegistration::STATUS_REGISTERED)->count(),
            'checked_in' => $meals->where('status', MealRegistration::STATUS_CHECKED_IN)->count(),
            'no_show' => $meals->where('status', MealRegistration::STATUS_NO_SHOW)->count(),
            'cancelled' => $cancelled,
            'cancelled_before' => $cancelled - $cancelledAfter,
            'cancelled_after' => $cancelledAfter,
            'transferred' => $meals->where('status', MealRegistration::STATUS_TRANSFERRED)->count(),
            'overrides' => $meals->filter(fn (MealRegistration $meal) => $overrideMealIds->has($meal->id))->count(),
        ];
    }

    private function timeline(Collection $meals, Carbon $start, Carbon $end, string $period, Collection $overrideMealIds): Collection
    {
        $bucketByDay = in_array($period, ['daily', 'weekly', 'monthly'], true)
            || ($period === 'custom' && $start->diffInDays($end) < 31);
        $buckets = collect();
        $cursor = $start->copy()->startOfDay();

        while ($cursor->lte($end)) {
            $bucketStart = $bucketByDay ? $cursor->copy()->startOfDay() : $cursor->copy()->startOfMonth();
            $bucketEnd = $bucketByDay ? $cursor->copy()->endOfDay() : $cursor->copy()->endOfMonth();
            if ($bucketStart->lt($start)) {
                $bucketStart = $start->copy();
            }
            if ($bucketEnd->gt($end)) {
                $bucketEnd = $end->copy();
            }

            $bucketMeals = $meals->filter(fn (MealRegistration $meal): bool => $meal->serve_date->betweenIncluded($bucketStart, $bucketEnd));
            $buckets->push([
                'label' => $bucketByDay ? $bucketStart->format('d/m') : $bucketStart->format('m/Y'),
                ...$this->countStatuses($bucketMeals, $overrideMealIds),
            ]);
            $cursor = $bucketByDay ? $bucketStart->addDay() : $bucketStart->startOfMonth()->addMonth();
        }

        return $buckets;
    }
}
