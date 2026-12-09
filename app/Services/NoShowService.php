<?php

namespace App\Services;

use App\Models\MealAttendance;

class NoShowService
{
    public function mark(string $date, string $mealType): int
    {
        $query = MealAttendance::query()
            ->whereDate('meal_date', $date)
            ->where('status', 'registered')
            ->where('is_active', true);

        if ($mealType !== 'all') {
            $query->where(function ($query) use ($mealType) {
                $query->where('meal_type', $mealType)->orWhere('meal_type', 'both');
            });
        }

        return $query->update([
            'status' => 'no_show',
            'is_active' => false,
        ]);
    }

    public function markDue(): int
    {
        $today = today();
        $now = now();
        $changed = $this->markBefore($today->copy()->subDay()->toDateString());

        if ($now->greaterThanOrEqualTo($today->copy()->setTime(12, 30))) {
            $changed += $this->mark($today->toDateString(), 'lunch');
        }
        if ($now->greaterThanOrEqualTo($today->copy()->setTime(18, 30))) {
            $changed += $this->mark($today->toDateString(), 'dinner');
        }

        return $changed;
    }

    private function markBefore(string $date): int
    {
        return MealAttendance::query()
            ->whereDate('meal_date', '<=', $date)
            ->where('status', 'registered')
            ->where('is_active', true)
            ->update(['status' => 'no_show', 'is_active' => false]);
    }
}
