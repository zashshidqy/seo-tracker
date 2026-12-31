<?php

namespace App\Console\Commands;

use App\Enums\GscDataState;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Models\GscSyncRun;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\Google\SearchConsole\GscSyncService;
use Illuminate\Console\Command;

class DispatchScheduledGscSyncCommand extends Command
{
    protected $signature = 'app:dispatch-gsc-sync {--days=28 : Trailing Pacific Time window length in days}';

    protected $description = 'Dispatch queued Google Search Console sync jobs for default report presets without running HTTP calls inline';

    /**
     * @return list<GscDimensionPreset>
     */
    public static function defaultPresets(): array
    {
        return [
            GscDimensionPreset::DailyOverview,
            GscDimensionPreset::PagePerformance,
            GscDimensionPreset::QueryPerformance,
            GscDimensionPreset::QueryPagePerformance,
        ];
    }

    public function handle(GscConnectionService $connectionService, GscSyncService $syncService): int
    {
        $connection = $connectionService->activeConnection();

        if ($connection === null || blank($connection->property_url)) {
            $this->info('Skipped scheduled GSC sync: no active Google connection with a selected property.');

            return self::SUCCESS;
        }

        $days = max(1, min((int) $this->option('days'), 90));
        $endDate = now('America/Los_Angeles')->subDays(2)->toDateString();
        $startDate = now('America/Los_Angeles')->subDays($days + 2)->toDateString();

        $dispatched = 0;
        $skipped = 0;

        foreach (self::defaultPresets() as $preset) {
            $alreadyPending = GscSyncRun::query()
                ->where('connection_id', $connection->id)
                ->where('property_url', (string) $connection->property_url)
                ->where('report_type', GscReportType::Web->value)
                ->where('start_date', $startDate)
                ->where('end_date', $endDate)
                ->whereIn('status', [SyncStatus::Queued->value, SyncStatus::Running->value])
                ->get()
                ->contains(static fn (GscSyncRun $run): bool => array_values((array) $run->dimension_schema) === $preset->dimensions());

            if ($alreadyPending) {
                $skipped++;

                continue;
            }

            $syncService->requestSync(
                connection: $connection,
                reportType: GscReportType::Web,
                preset: $preset,
                startDate: $startDate,
                endDate: $endDate,
                dataState: GscDataState::Final,
                actor: null,
                runSync: false,
            );

            $dispatched++;
        }

        $this->info("Scheduled GSC sync dispatch complete: dispatched={$dispatched}, skipped={$skipped} ({$startDate}..{$endDate} PT).");

        return self::SUCCESS;
    }
}
