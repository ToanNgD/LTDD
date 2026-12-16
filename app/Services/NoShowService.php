<?php

namespace App\Services;

use App\Models\MealRegistration;
use Carbon\Carbon;

class NoShowService
{
    public function __construct(protected TimeSyncService $timeSync) {}

    public function markDue(): int
    {
        $query = MealRegistration::query()
            ->whereDate('serve_date', '<=', Carbon::today()->toDateString())
            ->where('status', MealRegistration::STATUS_REGISTERED);
        $beforeCount = (clone $query)->count();

        $this->timeSync->syncTimeBasedStatuses();

        return max(0, $beforeCount - (clone $query)->count());
    }
}
