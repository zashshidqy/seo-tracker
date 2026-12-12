<?php

namespace App\Console\Commands;

use App\Services\Google\OAuth\GscConnectionService;
use App\Services\KeywordMonitor\KeywordMonitorSyncService;
use Illuminate\Console\Command;

class DispatchKeywordMonitorSyncCommand extends Command
{
    protected $signature = 'app:dispatch-keyword-monitor-sync
        {--days=28 : Trailing Pacific Time window length in days}
        {--type=automatic : Sync trigger type (automatic|manual)}';

    protected $description = 'Dispatch queued weekly Keyword Monitor sync job from Google Search Console without running HTTP calls inline';

    public function handle(
        GscConnectionService $connectionService,
        KeywordMonitorSyncService $syncService,
    ): int {
        $connection = $connectionService->activeConnection();

        if ($connection === null || blank($connection->property_url)) {
            $this->info('Skipped Keyword Monitor sync: no active Google Search Console connection with a selected property.');

            return self::SUCCESS;
        }

        $days = max(7, min((int) $this->option('days'), 90));
        $type = (string) $this->option('type') === 'manual' ? 'manual' : 'automatic';
        $endDate = now('America/Los_Angeles')->subDays(2)->toDateString();
        $startDate = now('America/Los_Angeles')->subDays($days + 1)->toDateString();

        $result = $syncService->requestSync(
            connection: $connection,
            syncType: $type,
            startDate: $startDate,
            endDate: $endDate,
            actor: null,
            runSync: false,
        );

        if ($result['already_running']) {
            $this->info("Skipped Keyword Monitor sync: sync #{$result['sync']->id} is already {$result['sync']->status->value}.");

            return self::SUCCESS;
        }

        $this->info("Dispatched Keyword Monitor sync #{$result['sync']->id} ({$type}, {$startDate}..{$endDate} PT).");

        return self::SUCCESS;
    }
}
