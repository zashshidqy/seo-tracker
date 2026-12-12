<?php

namespace App\Console\Commands;

use App\Models\ManagedKeyword;
use App\Services\Serp\SerpProviderManager;
use App\Services\Serp\SerpRankSyncService;
use Illuminate\Console\Command;

class DispatchSerpRankSyncCommand extends Command
{
    protected $signature = 'app:dispatch-serp-rank-sync
        {--type=automatic : Sync trigger type (automatic|manual)}
        {--device=both : Device scope (desktop|mobile|both)}';

    protected $description = 'Dispatch queued weekly SERP rank tracking job for all active managed keywords (Indonesia Desktop & Mobile)';

    public function handle(
        SerpProviderManager $providerManager,
        SerpRankSyncService $syncService,
    ): int {
        $activeCount = ManagedKeyword::query()->where('is_active', true)->count();

        if ($activeCount === 0) {
            $this->info('Skipped SERP rank sync: no active managed keywords.');

            return self::SUCCESS;
        }

        if (! $providerManager->activeProvider()->isConfigured()) {
            $this->warn('Skipped SERP rank sync: SERP provider is not configured.');

            return self::SUCCESS;
        }

        $type = (string) $this->option('type') === 'manual' ? 'manual' : 'automatic';
        $device = in_array((string) $this->option('device'), SerpRankSyncService::VALID_SCOPES, true)
            ? (string) $this->option('device')
            : 'both';

        $result = $syncService->requestSync(
            syncType: $type,
            deviceScope: $device,
            keyword: null,
            actor: null,
            runSync: false,
        );

        if ($result['already_running']) {
            $this->info("Skipped SERP rank sync: sync #{$result['sync']->id} is already {$result['sync']->status}.");

            return self::SUCCESS;
        }

        $this->info("Dispatched SERP rank sync #{$result['sync']->id} ({$type}, device={$device}, total_checks={$result['sync']->total_checks}).");

        return self::SUCCESS;
    }
}
