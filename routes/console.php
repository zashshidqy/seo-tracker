<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Scheduler only dispatches queued jobs (never runs heavy HTTP/API calls inline).
Schedule::command('app:dispatch-gsc-sync')
    ->dailyAt('02:30')
    ->timezone((string) config('app.timezone', 'Asia/Jakarta'))
    ->withoutOverlapping();

// Weekly Keyword Monitor (Beta) GSC sync — active only when the feature flag is enabled.
if ((bool) config('seo.features.keyword_monitor', false)) {
    Schedule::command('app:dispatch-keyword-monitor-sync')
        ->weeklyOn(1, '03:00')
        ->timezone((string) config('app.timezone', 'Asia/Jakarta'))
        ->withoutOverlapping();
}

// Weekly SERP Intelligence Engine tracking (strictly no-op unless Master Admin enabled SERP provider)
Schedule::command('app:run-weekly-serp-tracking --limit=50')
    ->weeklyOn(1, '04:00')
    ->timezone((string) config('app.timezone', 'Asia/Jakarta'))
    ->withoutOverlapping();

// Weekly free Competitor Website Change Monitoring (public HTML diff, zero paid API)
Schedule::command('app:monitor-competitor-changes --max-pages=10')
    ->weeklyOn(1, '04:30')
    ->timezone((string) config('app.timezone', 'Asia/Jakarta'))
    ->withoutOverlapping();

// Daily Trial Lifecycle, Grace Period reminders, Scheduled Purge & IP signal retention pruning
Schedule::command('app:process-trial-lifecycle')
    ->dailyAt('01:30')
    ->timezone((string) config('app.timezone', 'Asia/Jakarta'))
    ->withoutOverlapping();
