<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Phase 2 — patient online booking: release unpaid holds whose hold_expires_at passed.
// Run in production with a system cron: * * * * * php artisan schedule:run
// or locally while testing: php artisan schedule:work
Schedule::command('appointments:release-holds')
    ->everyMinute()
    ->withoutOverlapping();
