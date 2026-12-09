<?php

namespace App\Services;

use App\Models\MealAttendance;
use Illuminate\Support\Carbon;

class MealReportService
{
    public function monthlySummary(string $month): array
    {
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();

        $rows = MealAttendance::query()
            ->with('user.employeeProfile')
            ->whereBetween('meal_date', [$start, $end])
            ->whereIn('status', ['registered', 'checked_in', 'no_show', 'cancelled'])
            ->get()
            ->groupBy('user_id')
            ->map(function ($meals) {
                $user = $meals->first()->user;

                return [
                    'name' => $user?->employeeProfile?->full_name ?: $user?->email,
                    'employee_id' => $user?->employeeProfile?->student_id_no,
                    'department' => $user?->employeeProfile?->department,
                    'registered' => $meals->whereIn('status', ['registered', 'checked_in'])->count(),
                    'checked_in' => $meals->where('status', 'checked_in')->count(),
                    'no_show' => $meals->where('status', 'no_show')->count(),
                    'cancelled' => $meals->where('status', 'cancelled')->count(),
                ];
            })->values();

        return [
            'month' => $month,
            'rows' => $rows,
            'unitCost' => (int) config('qlba.meal_cost', 60000),
            'totalMeals' => $rows->sum('registered'),
        ];
    }
}
