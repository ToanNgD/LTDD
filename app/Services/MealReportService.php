<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\MealRegistration;
use Illuminate\Support\Carbon;

class MealReportService
{
    public function monthlySummary(string $month): array
    {
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();

        $meals = MealRegistration::query()
            ->with(['user.department'])
            ->whereBetween('serve_date', [$start, $end])
            ->get()
            ->groupBy('user_id');

        $cancelledAfterCountIds = AuditLog::query()
            ->where('entity_type', 'meal_registration')
            ->where('action', 'cancel_after_meal_count_close')
            ->whereIn('entity_id', $meals->flatten()->pluck('id'))
            ->pluck('entity_id')
            ->all();

        $rows = $meals->map(function ($userMeals) use ($cancelledAfterCountIds) {
            $user = $userMeals->first()->user;
            $cancelledAfterCount = $userMeals->whereIn('id', $cancelledAfterCountIds)->count();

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
                'cancelled_after_count' => $cancelledAfterCount,
            ];
        })->values();

        return [
            'month' => $month,
            'rows' => $rows,
            'totalMeals' => $rows->sum('registered'),
            'cancelledAfterCount' => $rows->sum('cancelled_after_count'),
        ];
    }
}
