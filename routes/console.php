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

// v2 Track 1 (J-03): reconcile pending/unknown online payments with the gateway.
// NOTE for merge: Track 2's `taban:prune-expired-otps` schedule entry must also
// be kept in this file when the v2 tracks are combined.
Schedule::command('taban:reconcile-unknown-payments')
    ->everyTenMinutes()
    ->withoutOverlapping();

Schedule::command('taban:prune-expired-otps --hours=24')
    ->hourly()
    ->withoutOverlapping();
