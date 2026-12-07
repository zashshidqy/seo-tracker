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
