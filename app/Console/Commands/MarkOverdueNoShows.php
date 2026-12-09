<?php

namespace App\Console\Commands;

use App\Services\NoShowService;
use Illuminate\Console\Command;

class MarkOverdueNoShows extends Command
{
    protected $signature = 'qlba:mark-no-shows';

    protected $description = 'Mark registered meals as no-show after the service cutoff';

    public function handle(NoShowService $service): int
    {
        $count = $service->markDue();
        $this->info("Updated {$count} meal attendance records.");

        return self::SUCCESS;
    }
}
