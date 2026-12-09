<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('qlba:mark-no-shows')->everyMinute()->withoutOverlapping();
Schedule::command('qlba:expire-menu-approvals')->everyMinute()->withoutOverlapping();
