<?php

namespace App\Console\Commands;

use App\Services\MenuService;
use Illuminate\Console\Command;

class ExpireMenuApprovals extends Command
{
    protected $signature = 'qlba:expire-menu-approvals';

    protected $description = 'Synchronize weekly menu approval deadlines';

    public function handle(MenuService $service): int
    {
        $count = $service->syncApprovalDeadlines();
        $this->info("Updated {$count} menu approval deadlines.");

        return self::SUCCESS;
    }
}
