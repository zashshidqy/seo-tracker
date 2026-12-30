<?php

namespace App\Services\Google\SearchConsole;

use App\Enums\GscDataState;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Jobs\SyncGscPerformanceJob;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\User;
use App\Models\Website;
use App\Services\ActivityLogger;
use App\Services\Keywords\KeywordInventoryService;

class GscSyncService
{
    public function __construct(
        private readonly GscSearchAnalyticsClient $analyticsClient,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function requestSync(
        GscConnection $connection,
        GscReportType $reportType,
        GscDimensionPreset $preset,
        string $startDate,
        string $endDate,
        GscDataState $dataState = GscDataState::Final,
        ?User $actor = null,
        bool $runSync = false,
        ?string $ipAddress = null,
        ?int $websiteId = null,
    ): GscSyncRun {
        if (! $runSync) {
            $existingPending = GscSyncRun::query()
                ->where('connection_id', $connection->id)
                ->where('property_url', (string) $connection->property_url)
                ->where('report_type', $reportType->value)
                ->where('start_date', $startDate)
                ->where('end_date', $endDate)
                ->whereIn('status', [SyncStatus::Queued->value, SyncStatus::Running->value])
                ->latest('id')
                ->get()
                ->first(static fn (GscSyncRun $run): bool => array_values((array) $run->dimension_schema) === $preset->dimensions());

            if ($existingPending !== null) {
                return $existingPending;
            }
        }

        $syncRun = GscSyncRun::query()->create([
            'website_id' => $websiteId ?? $connection->website_id,
            'connection_id' => $connection->id,
            'property_url' => (string) $connection->property_url,
            'report_type' => $reportType,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'dimension_schema' => $preset->dimensions(),
            'data_state' => $dataState,
            'status' => SyncStatus::Queued,
            'rows_received' => 0,
        ]);

        $this->activityLogger->log(
            action: 'gsc.sync_requested',
            actor: $actor,
            subject: $syncRun,
            metadata: [
                'report_type' => $reportType->value,
                'preset' => $preset->value,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'run_sync' => $runSync,
            ],
            ipAddress: $ipAddress
        );

        if ($runSync) {
            return $this->execute($syncRun);
        }

        SyncGscPerformanceJob::dispatch($syncRun->id)
            ->onQueue((string) config('queue.connections.database.queue', 'default'))
            ->afterCommit();

        return $syncRun;
    }

    /**
     * Execute a sync run idempotently using logical unique keys (never duplicates rows).
     */
    public function execute(GscSyncRun $syncRun, ?int $rowLimit = null, int $baseBackoffMs = 200): GscSyncRun
    {
        $syncRun->loadMissing('connection');
        $connection = $syncRun->connection;

        if ($connection === null || ! $connection->isConnected() || blank($syncRun->property_url)) {
            $syncRun->update([
                'status' => SyncStatus::Failed,
                'error_code' => 'GSC_DISCONNECTED',
                'error_message' => 'Koneksi Google Search Console tidak aktif atau properti belum dipilih.',
                'completed_at' => now(),
            ]);

            return $syncRun->fresh();
        }

        $syncRun->update([
            'status' => SyncStatus::Running,
            'started_at' => now(),
            'error_code' => null,
            'error_message' => null,
        ]);

        $schema = array_values((array) $syncRun->dimension_schema);
        $startDate = $syncRun->start_date?->toDateString() ?? now('America/Los_Angeles')->subDays(28)->toDateString();
        $endDate = $syncRun->end_date?->toDateString() ?? now('America/Los_Angeles')->subDays(2)->toDateString();

        try {
            $rows = $this->analyticsClient->queryAll(
                connection: $connection,
                propertyUrl: $syncRun->property_url,
                reportType: $syncRun->report_type ?? GscReportType::Web,
                startDate: $startDate,
                endDate: $endDate,
                dimensions: $schema,
                dataState: $syncRun->data_state ?? GscDataState::Final,
                rowLimit: $rowLimit,
                baseBackoffMs: $baseBackoffMs,
            );
        } catch (GscApiException $exception) {
            $syncRun->update([
                'status' => SyncStatus::Failed,
                'error_code' => $exception->errorCode,
                'error_message' => $exception->getMessage(),
                'completed_at' => now(),
            ]);

            $mappedStatus = match ($exception->errorCode) {
                'OAUTH_ACCESS_REVOKED' => 'access_revoked',
                'OAUTH_REFRESH_TOKEN_MISSING', 'OAUTH_REFRESH_FAILED' => 'token_expired',
                'GSC_PERMISSION_DENIED' => 'permission_insufficient',
                'GSC_QUOTA_EXCEEDED', 'GSC_NETWORK_ERROR', 'OAUTH_NETWORK_ERROR' => 'google_api_unavailable',
                default => 'sync_error',
            };

            $connection->update([
                'connection_status' => $mappedStatus,
                'last_error_code' => $exception->errorCode,
                'last_error_message' => $exception->getMessage(),
            ]);

            if ($syncRun->website_id !== null) {
                Website::query()->where('id', $syncRun->website_id)->update([
                    'gsc_connection_status' => $mappedStatus,
                    'gsc_last_error' => $exception->getMessage(),
                ]);
            }

            return $syncRun->fresh();
        }

        $propertyHash = GscPerformanceRow::hashProperty($syncRun->property_url);
        $now = now();
        $upsertPayload = [];

        foreach ($rows as $row) {
            $dimensionMap = [];
            foreach ($schema as $index => $dimensionName) {
                $dimensionMap[$dimensionName] = $row['keys'][$index] ?? '';
            }

            $upsertPayload[] = [
                'connection_id' => $connection->id,
                'sync_run_id' => $syncRun->id,
                'property_url' => $syncRun->property_url,
                'property_hash' => $propertyHash,
                'report_type' => ($syncRun->report_type ?? GscReportType::Web)->value,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'dimension_schema' => json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'dimensions' => json_encode($dimensionMap, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'dimensions_hash' => GscPerformanceRow::hashDimensions($schema, $dimensionMap),
                'clicks' => $row['clicks'],
                'impressions' => $row['impressions'],
                'ctr' => $row['ctr'],
                'position' => $row['position'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($upsertPayload, 500) as $chunk) {
            GscPerformanceRow::query()->upsert(
                $chunk,
                ['connection_id', 'property_hash', 'report_type', 'start_date', 'end_date', 'dimensions_hash'],
                ['sync_run_id', 'clicks', 'impressions', 'ctr', 'position', 'updated_at']
            );
        }

        $syncRun->update([
            'status' => SyncStatus::Completed,
            'rows_received' => count($rows),
            'completed_at' => now(),
        ]);

        $connection->update([
            'last_synced_at' => now(),
            'last_error_code' => null,
            'last_error_message' => null,
        ]);

        if ($syncRun->website_id !== null) {
            Website::query()->where('id', $syncRun->website_id)->update([
                'gsc_last_synced_at' => now(),
                'gsc_last_error' => null,
            ]);
        }

        // Automatically refresh Website Keyword Inventory when GSC query data completes
        if (in_array('query', $schema, true)) {
            $website = Website::query()
                ->where(function ($q) use ($syncRun, $connection): void {
                    if ($syncRun->website_id !== null) {
                        $q->where('id', $syncRun->website_id);
                    } elseif ($connection->website_id !== null) {
                        $q->where('id', $connection->website_id);
                    } else {
                        $q->where('gsc_property_url', $syncRun->property_url);
                    }
                })
                ->first();

            if ($website !== null) {
                app(KeywordInventoryService::class)->syncForWebsite($website);
            }
        }

        return $syncRun->fresh();
    }
}
