<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Department;
use Illuminate\Database\Eloquent\Builder;
use App\Models\MealRegistration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class MealReportService
{
    /** @param array{period?: string, date?: string, from?: string, to?: string} $filters */
    public function summary(array $filters): array
    {
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        [$start, $end, $period, $periodLabel] = $this->dateRange($filters);

        $meals = MealRegistration::query()
            ->with(['user.department'])
            ->whereBetween('serve_date', [$start->toDateString(), $end->toDateString()])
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

        $mealIds = $meals->pluck('id');
        $cancelledAfterCountIds = AuditLog::query()
            ->where('entity_type', 'meal_registration')
            ->where('action', 'cancel_after_meal_count_close')
            ->whereIn('entity_id', $mealIds)
            ->pluck('entity_id');

        $rows = $meals->groupBy('user_id')->map(function (Collection $userMeals) use ($cancelledAfterCountIds): array {
            $user = $userMeals->first()->user;

            return [
                'name' => $user?->full_name ?: $user?->email,
                'employee_id' => $user?->employee_code,
                'department' => $user?->department?->name,
                'registered' => $userMeals->whereIn('status', [
                    MealRegistration::STATUS_REGISTERED,
                    MealRegistration::STATUS_CHECKED_IN,
                    MealRegistration::STATUS_NO_SHOW,
                ])->count(),
                'checked_in' => $userMeals->where('status', MealRegistration::STATUS_CHECKED_IN)->count(),
                'no_show' => $userMeals->where('status', MealRegistration::STATUS_NO_SHOW)->count(),
                'cancelled' => $userMeals->where('status', MealRegistration::STATUS_CANCELLED)->count(),
                'transferred' => $userMeals->where('status', MealRegistration::STATUS_TRANSFERRED)->count(),
                'cancelled_after_count' => $userMeals->whereIn('id', $cancelledAfterCountIds)->count(),
            ];
        })->values();

        $totals = $this->countStatuses($meals);
        $timeline = $this->timeline($meals, $start, $end, $period);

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
            'cancelledAfterCount' => $rows->sum('cancelled_after_count'),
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

    private function countStatuses(Collection $meals): array
    {
        return [
            'registered' => $meals->whereIn('status', [MealRegistration::STATUS_REGISTERED, MealRegistration::STATUS_CHECKED_IN, MealRegistration::STATUS_NO_SHOW])->count(),
            'checked_in' => $meals->where('status', MealRegistration::STATUS_CHECKED_IN)->count(),
            'no_show' => $meals->where('status', MealRegistration::STATUS_NO_SHOW)->count(),
            'cancelled' => $meals->where('status', MealRegistration::STATUS_CANCELLED)->count(),
            'transferred' => $meals->where('status', MealRegistration::STATUS_TRANSFERRED)->count(),
        ];
    }

    private function timeline(Collection $meals, Carbon $start, Carbon $end, string $period): Collection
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

            $bucketMeals = $meals->filter(fn (MealRegistration $meal): bool => $meal->serve_date->betweenIncluded($bucketStart, $bucketEnd)
            );
            $buckets->push([
                'label' => $bucketByDay ? $bucketStart->format('d/m') : $bucketStart->format('m/Y'),
                ...$this->countStatuses($bucketMeals),
            ]);
            $cursor = $bucketByDay ? $bucketStart->addDay() : $bucketStart->startOfMonth()->addMonth();
        }

        return $buckets;
    }
}
