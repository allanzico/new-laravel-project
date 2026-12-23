<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Laravel\Sanctum\Sanctum;

Artisan::command('starter:schedule-status', function () {
    echo Cache::get('starter:last-schedule', 'Waiting for the first scheduled run.').PHP_EOL;
});

Schedule::call(fn () => Cache::put('starter:last-schedule', now()->toIso8601String(), 3600))
    ->name('starter:heartbeat')->everyMinute()->withoutOverlapping(2);
Schedule::call(function () {
    DB::table('audit_events')->where('created_at', '<', now()->subDays(max(1, config('starter.retention_days'))))->delete();
})->name('starter:prune-audit')->daily()->onOneServer()->withoutOverlapping(30);

if (class_exists(Sanctum::class)) {
    Schedule::command('sanctum:prune-expired --hours=24')->daily()->onOneServer();
}
