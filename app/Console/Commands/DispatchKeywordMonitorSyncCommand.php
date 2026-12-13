<?php

namespace App\Console\Commands;

use App\Services\Google\OAuth\GscConnectionService;
use App\Services\KeywordMonitor\KeywordMonitorSyncService;
use Illuminate\Console\Command;

class DispatchKeywordMonitorSyncCommand extends Command
{
    protected $signature = 'app:dispatch-keyword-monitor-sync
        {--days=28 : Trailing Pacific Time window length in days}
        {--type=automatic : Sync trigger type (automatic|manual)}
        {--scope=both : Sync scope (both|keyword_monitor|article_performance)}
        {--country=ID : Country filter (ID|all)}
        {--device=desktop_mobile : Device sync mode (desktop_mobile|desktop|mobile|all)}';

    protected $description = 'Dispatch queued weekly GSC Keyword Monitor & Article Performance sync jobs without running HTTP calls inline';

    public function handle(
        GscConnectionService $connectionService,
        KeywordMonitorSyncService $syncService,
    ): int {
        $connection = $connectionService->activeConnection();

        if ($connection === null || blank($connection->property_url)) {
            $this->info('Skipped GSC keyword/article sync: no active Google Search Console connection with a selected property.');

            return self::SUCCESS;
        }

        $days = max(7, min((int) $this->option('days'), 90));
        $type = (string) $this->option('type') === 'manual' ? 'manual' : 'automatic';
        $country = strtoupper(trim((string) $this->option('country'))) === 'ID' ? 'ID' : 'all';
        $device = strtolower(trim((string) $this->option('device')));
        if (! in_array($device, KeywordMonitorSyncService::VALID_SYNC_DEVICES, true)) {
            $device = 'desktop_mobile';
        }

        $scopeOption = strtolower(trim((string) $this->option('scope')));
        $scopes = match ($scopeOption) {
            KeywordMonitorSyncService::SCOPE_KEYWORD_MONITOR => [KeywordMonitorSyncService::SCOPE_KEYWORD_MONITOR],
            KeywordMonitorSyncService::SCOPE_ARTICLE_PERFORMANCE => [KeywordMonitorSyncService::SCOPE_ARTICLE_PERFORMANCE],
            default => [
                KeywordMonitorSyncService::SCOPE_KEYWORD_MONITOR,
                KeywordMonitorSyncService::SCOPE_ARTICLE_PERFORMANCE,
            ],
        };

        $endDate = now('America/Los_Angeles')->subDays(2)->toDateString();
        $startDate = now('America/Los_Angeles')->subDays($days + 1)->toDateString();

        foreach ($scopes as $scope) {
            $result = $syncService->requestSync(
                connection: $connection,
                syncType: $type,
                startDate: $startDate,
                endDate: $endDate,
                actor: null,
                runSync: false,
                syncScope: $scope,
                device: $device,
                countryCode: $country,
            );

            if ($result['already_running']) {
                $this->info("Skipped {$scope} sync: sync #{$result['sync']->id} is already {$result['sync']->status->value}.");

                continue;
            }

            $this->info("Dispatched {$scope} sync #{$result['sync']->id} ({$type}, {$device}, {$country}, {$startDate}..{$endDate} PT).");
        }

        return self::SUCCESS;
    }
}
