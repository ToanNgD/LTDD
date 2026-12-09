<?php

namespace App\Console\Commands;

use App\Services\DailyMenuService;
use Illuminate\Console\Command;

class ExpireMenuApprovals extends Command
{
    protected $signature = 'qlba:expire-menu-approvals';

    protected $description = 'Mark overdue menu approval requests as expired';

    public function handle(DailyMenuService $service): int
    {
        $count = $service->expirePastDeadlines();
        $this->info("Expired {$count} menu approval requests.");

        return self::SUCCESS;
    }
}
