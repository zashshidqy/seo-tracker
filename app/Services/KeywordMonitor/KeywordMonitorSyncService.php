<?php

namespace App\Services\KeywordMonitor;

use App\Enums\GscDataState;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Jobs\SyncKeywordMonitorJob;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\KeywordDailyMetric;
use App\Models\KeywordPageMetric;
use App\Models\KeywordSyncHistory;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Articles\UrlNormalizer;
use App\Services\Google\SearchConsole\GscApiException;
use App\Services\Google\SearchConsole\GscSearchAnalyticsClient;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class KeywordMonitorSyncService
{
    public const DEFAULT_WINDOW_DAYS = 28;

    public const LOCK_TTL_SECONDS = 300;

    public const SCOPE_ALL = 'all';

    public const SCOPE_KEYWORD_MONITOR = 'keyword_monitor';

    public const SCOPE_ARTICLE_PERFORMANCE = 'article_performance';

    public const VALID_SCOPES = [
        self::SCOPE_ALL,
        self::SCOPE_KEYWORD_MONITOR,
        self::SCOPE_ARTICLE_PERFORMANCE,
    ];

    public const VALID_SYNC_DEVICES = ['all', 'desktop', 'mobile', 'desktop_mobile'];

    public const VALID_COUNTRIES = ['all', 'ID'];

    public function __construct(
        private readonly GscSearchAnalyticsClient $analyticsClient,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Request a manual or automatic GSC sync via queue (or sync mode).
     * Deduplicates concurrent pending/running requests per (connection, sync_scope) so
     * Keyword Monitor and Article Performance maintain independent sync status and history.
     *
     * @return array{sync: KeywordSyncHistory, already_running: bool}
     */
    public function requestSync(
        GscConnection $connection,
        string $syncType = 'manual',
        ?string $startDate = null,
        ?string $endDate = null,
        ?User $actor = null,
        bool $runSync = false,
        ?string $ipAddress = null,
        GscReportType $reportType = GscReportType::Web,
        string $syncScope = self::SCOPE_ALL,
        string $device = 'all',
        string $countryCode = 'all',
    ): array {
        $normalizedType = $syncType === 'automatic' ? 'automatic' : 'manual';
        $normalizedScope = in_array($syncScope, self::VALID_SCOPES, true) ? $syncScope : self::SCOPE_ALL;
        $normalizedDevice = in_array(strtolower(trim($device)), self::VALID_SYNC_DEVICES, true)
            ? strtolower(trim($device))
            : 'all';
        $normalizedCountry = strtoupper(trim($countryCode)) === 'ID' ? 'ID' : 'all';

        $existingPending = KeywordSyncHistory::query()
            ->where('connection_id', $connection->id)
            ->where('sync_scope', $normalizedScope)
            ->whereIn('status', [SyncStatus::Queued->value, SyncStatus::Running->value])
            ->latest('id')
            ->first();

        if ($existingPending !== null) {
            return [
                'sync' => $existingPending,
                'already_running' => true,
            ];
        }

        // Use finalized Pacific Time range (end at PT - 2 days to avoid unfinalized today's data).
        $resolvedEnd = $endDate !== null && $endDate !== ''
            ? $endDate
            : now('America/Los_Angeles')->subDays(2)->toDateString();
        $resolvedStart = $startDate !== null && $startDate !== ''
            ? $startDate
            : now('America/Los_Angeles')->subDays(self::DEFAULT_WINDOW_DAYS + 1)->toDateString();

        $dimensionsUsed = match ($normalizedScope) {
            self::SCOPE_KEYWORD_MONITOR => [['query', 'date']],
            self::SCOPE_ARTICLE_PERFORMANCE => [['query', 'page', 'date']],
            default => [['query', 'date'], ['query', 'page', 'date']],
        };

        $history = KeywordSyncHistory::query()->create([
            'connection_id' => $connection->id,
            'triggered_by' => $actor?->id,
            'property_url' => (string) $connection->property_url,
            'search_type' => $reportType->value,
            'sync_scope' => $normalizedScope,
            'device' => $normalizedDevice,
            'country_code' => $normalizedCountry,
            'dimensions_used' => $dimensionsUsed,
            'sync_type' => $normalizedType,
            'status' => SyncStatus::Queued,
            'start_date' => $resolvedStart,
            'end_date' => $resolvedEnd,
            'rows_received' => 0,
            'requests_count' => 0,
            'rows_saved' => 0,
            'rows_updated' => 0,
            'duplicates_prevented' => 0,
            'fetch_completed' => false,
            'keywords_processed' => 0,
            'pages_processed' => 0,
        ]);

        $this->activityLogger->log(
            action: 'keyword_monitor.sync_requested',
            actor: $actor,
            subject: $history,
            metadata: [
                'sync_type' => $normalizedType,
                'sync_scope' => $normalizedScope,
                'device' => $normalizedDevice,
                'country_code' => $normalizedCountry,
                'search_type' => $reportType->value,
                'start_date' => $resolvedStart,
                'end_date' => $resolvedEnd,
                'run_sync' => $runSync,
            ],
            ipAddress: $ipAddress
        );

        if ($runSync) {
            return [
                'sync' => $this->execute($history),
                'already_running' => false,
            ];
        }

        SyncKeywordMonitorJob::dispatch($history->id)
            ->onQueue((string) config('queue.connections.database.queue', 'default'))
            ->afterCommit();

        return [
            'sync' => $history,
            'already_running' => false,
        ];
    }

    /**
     * Execute GSC Search Analytics sync strictly scoped by sync_scope, device, and country.
     * - `keyword_monitor`: fetches `['query', 'date']` -> `keyword_daily_metrics`
     * - `article_performance`: fetches `['query', 'page', 'date']` -> `keyword_page_metrics`
     * - `all`: fetches both cleanly in separate queries
     * - `desktop_mobile`: executes independent API calls for `desktop` and `mobile` so devices are NEVER merged.
     *
     * Never deletes historical metrics when a sync fails.
     */
    public function execute(KeywordSyncHistory $history, ?int $rowLimit = null, int $baseBackoffMs = 200): KeywordSyncHistory
    {
        $history->loadMissing('connection');
        $connection = $history->connection;

        if ($connection === null || ! $connection->isConnected() || blank($history->property_url)) {
            $history->update([
                'status' => SyncStatus::Failed,
                'error_code' => 'GSC_DISCONNECTED',
                'error_message' => 'Koneksi Google Search Console tidak aktif atau properti belum dipilih.',
                'finished_at' => now(),
            ]);

            return $history->fresh();
        }

        $syncScope = in_array((string) $history->sync_scope, self::VALID_SCOPES, true)
            ? (string) $history->sync_scope
            : self::SCOPE_ALL;

        $lock = Cache::lock("keyword-monitor-sync:{$connection->id}:{$syncScope}", self::LOCK_TTL_SECONDS);
        if (! $lock->get()) {
            $history->update([
                'status' => SyncStatus::Failed,
                'error_code' => 'SYNC_ALREADY_IN_PROGRESS',
                'error_message' => 'Sinkronisasi lain untuk modul ini sedang berjalan. Tunggu hingga selesai sebelum memulai ulang.',
                'finished_at' => now(),
            ]);

            return $history->fresh();
        }

        $startedAtMicro = microtime(true);

        try {
            $history->update([
                'status' => SyncStatus::Running,
                'started_at' => now(),
                'error_code' => null,
                'error_message' => null,
            ]);

            $reportType = GscReportType::tryFrom((string) ($history->search_type ?: 'web')) ?? GscReportType::Web;
            $searchType = $reportType->value;
            $startDate = $history->start_date?->toDateString() ?? now('America/Los_Angeles')->subDays(self::DEFAULT_WINDOW_DAYS + 1)->toDateString();
            $endDate = $history->end_date?->toDateString() ?? now('America/Los_Angeles')->subDays(2)->toDateString();
            $countryCode = strtoupper(trim((string) ($history->country_code ?: 'all'))) === 'ID' ? 'ID' : 'all';

            $syncDeviceSetting = strtolower(trim((string) ($history->device ?: 'all')));
            $targetDevices = match ($syncDeviceSetting) {
                'desktop_mobile' => ['desktop', 'mobile'],
                'desktop' => ['desktop'],
                'mobile' => ['mobile'],
                default => ['all'],
            };

            $runKeywordScope = in_array($syncScope, [self::SCOPE_ALL, self::SCOPE_KEYWORD_MONITOR], true);
            $runArticleScope = in_array($syncScope, [self::SCOPE_ALL, self::SCOPE_ARTICLE_PERFORMANCE], true);

            $propertyHash = GscPerformanceRow::hashProperty($history->property_url);
            $now = now();

            $totalReceived = 0;
            $totalRequests = 0;
            $rowsSaved = 0;
            $rowsUpdated = 0;
            $inBatchDuplicates = 0;
            $fetchCompleted = true;
            $uniqueQueryHashes = [];
            $uniquePageHashes = [];
            $latestDataDate = null;
            $deviceAudit = [];

            foreach ($targetDevices as $device) {
                $filterGroups = GscSearchAnalyticsClient::buildDeviceCountryFilterGroups($device, $countryCode);

                $keywordQueryResult = null;
                $pageQueryResult = null;

                try {
                    if ($runKeywordScope) {
                        $keywordQueryResult = $this->analyticsClient->queryAllWithMetadata(
                            connection: $connection,
                            propertyUrl: $history->property_url,
                            reportType: $reportType,
                            startDate: $startDate,
                            endDate: $endDate,
                            dimensions: ['query', 'date'],
                            dataState: GscDataState::Final,
                            rowLimit: $rowLimit,
                            baseBackoffMs: $baseBackoffMs,
                            dimensionFilterGroups: $filterGroups,
                        );
                    }

                    if ($runArticleScope) {
                        $pageQueryResult = $this->analyticsClient->queryAllWithMetadata(
                            connection: $connection,
                            propertyUrl: $history->property_url,
                            reportType: $reportType,
                            startDate: $startDate,
                            endDate: $endDate,
                            dimensions: ['query', 'page', 'date'],
                            dataState: GscDataState::Final,
                            rowLimit: $rowLimit,
                            baseBackoffMs: $baseBackoffMs,
                            dimensionFilterGroups: $filterGroups,
                        );
                    }
                } catch (GscApiException $exception) {
                    $history->update([
                        'status' => SyncStatus::Failed,
                        'error_code' => $exception->errorCode,
                        'error_message' => $exception->getMessage(),
                        'duration_ms' => (int) round((microtime(true) - $startedAtMicro) * 1000),
                        'finished_at' => now(),
                    ]);

                    return $history->fresh();
                }

                $dailyAggregates = [];
                $pageAggregates = [];
                $devicePageHashes = [];

                if ($keywordQueryResult !== null) {
                    $totalReceived += count($keywordQueryResult['rows']);
                    $totalRequests += $keywordQueryResult['requests_count'];
                    $fetchCompleted = $fetchCompleted && $keywordQueryResult['completed'];

                    foreach ($keywordQueryResult['rows'] as $row) {
                        $query = trim((string) ($row['keys'][0] ?? ''));
                        $dataDate = trim((string) ($row['keys'][1] ?? ''));

                        if ($query === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataDate) !== 1) {
                            continue;
                        }

                        $queryHash = KeywordDailyMetric::hashQuery($query);
                        $clicks = max(0, (int) $row['clicks']);
                        $impressions = max(0, (int) $row['impressions']);
                        $position = $row['position'] !== null ? (float) $row['position'] : null;

                        $uniqueQueryHashes[$queryHash] = true;
                        if ($latestDataDate === null || $dataDate > $latestDataDate) {
                            $latestDataDate = $dataDate;
                        }

                        $dailyKey = "{$queryHash}|{$dataDate}";
                        if (isset($dailyAggregates[$dailyKey])) {
                            $inBatchDuplicates++;
                        } else {
                            $dailyAggregates[$dailyKey] = [
                                'query' => mb_substr($query, 0, 500),
                                'query_hash' => $queryHash,
                                'data_date' => $dataDate,
                                'clicks' => 0,
                                'impressions' => 0,
                                'weighted_pos_sum' => 0.0,
                                'weighted_impressions' => 0,
                                'unweighted_pos_sum' => 0.0,
                                'unweighted_count' => 0,
                            ];
                        }

                        $this->accumulateMetric($dailyAggregates[$dailyKey], $clicks, $impressions, $position);
                    }
                }

                if ($pageQueryResult !== null) {
                    $totalReceived += count($pageQueryResult['rows']);
                    $totalRequests += $pageQueryResult['requests_count'];
                    $fetchCompleted = $fetchCompleted && $pageQueryResult['completed'];

                    foreach ($pageQueryResult['rows'] as $row) {
                        $query = trim((string) ($row['keys'][0] ?? ''));
                        $pageUrl = trim((string) ($row['keys'][1] ?? ''));
                        $dataDate = trim((string) ($row['keys'][2] ?? ''));

                        if ($query === '' || $pageUrl === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataDate) !== 1) {
                            continue;
                        }

                        $queryHash = KeywordDailyMetric::hashQuery($query);
                        $pageUrlHash = $this->hashPageUrl($pageUrl);
                        $clicks = max(0, (int) $row['clicks']);
                        $impressions = max(0, (int) $row['impressions']);
                        $position = $row['position'] !== null ? (float) $row['position'] : null;

                        $uniqueQueryHashes[$queryHash] = true;
                        $uniquePageHashes[$pageUrlHash] = true;
                        $devicePageHashes[$pageUrlHash] = true;

                        if ($latestDataDate === null || $dataDate > $latestDataDate) {
                            $latestDataDate = $dataDate;
                        }

                        $pageKey = "{$queryHash}|{$pageUrlHash}|{$dataDate}";
                        if (isset($pageAggregates[$pageKey])) {
                            $inBatchDuplicates++;
                        } else {
                            $pageAggregates[$pageKey] = [
                                'query' => mb_substr($query, 0, 500),
                                'query_hash' => $queryHash,
                                'page_url' => mb_substr($pageUrl, 0, 2048),
                                'page_url_hash' => $pageUrlHash,
                                'data_date' => $dataDate,
                                'clicks' => 0,
                                'impressions' => 0,
                                'weighted_pos_sum' => 0.0,
                                'weighted_impressions' => 0,
                                'unweighted_pos_sum' => 0.0,
                                'unweighted_count' => 0,
                            ];
                        }

                        $this->accumulateMetric($pageAggregates[$pageKey], $clicks, $impressions, $position);
                    }
                }

                if ($dailyAggregates !== []) {
                    $existingDailyLookup = $this->loadExistingDailyKeys($connection->id, $propertyHash, $searchType, $device, $countryCode, $startDate, $endDate);
                    $dailyPayload = [];

                    foreach ($dailyAggregates as $dailyKey => $agg) {
                        $avgPos = $this->finalizePosition($agg);
                        $ctr = $agg['impressions'] > 0 ? $agg['clicks'] / $agg['impressions'] : 0.0;

                        if (isset($existingDailyLookup[$dailyKey])) {
                            $rowsUpdated++;
                        } else {
                            $rowsSaved++;
                        }

                        $dailyPayload[] = [
                            'connection_id' => $connection->id,
                            'sync_history_id' => $history->id,
                            'property_hash' => $propertyHash,
                            'search_type' => $searchType,
                            'device' => $device,
                            'country_code' => $countryCode,
                            'query' => $agg['query'],
                            'query_hash' => $agg['query_hash'],
                            'data_date' => $agg['data_date'],
                            'clicks' => $agg['clicks'],
                            'impressions' => $agg['impressions'],
                            'ctr' => $ctr,
                            'avg_position' => $avgPos,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    foreach (array_chunk($dailyPayload, 500) as $chunk) {
                        KeywordDailyMetric::query()->upsert(
                            $chunk,
                            ['connection_id', 'property_hash', 'search_type', 'device', 'country_code', 'query_hash', 'data_date'],
                            ['sync_history_id', 'query', 'clicks', 'impressions', 'ctr', 'avg_position', 'updated_at']
                        );
                    }
                }

                if ($pageAggregates !== []) {
                    $existingPageLookup = $this->loadExistingPageKeys($connection->id, $propertyHash, $searchType, $device, $countryCode, $startDate, $endDate);

                    // Match local Articles strictly by normalized_url_hash (never by title or fallback)
                    $articlesByHash = $devicePageHashes !== []
                        ? Article::withTrashed()
                            ->whereIn('normalized_url_hash', array_keys($devicePageHashes))
                            ->get(['id', 'title', 'normalized_url_hash'])
                            ->keyBy('normalized_url_hash')
                        : collect();

                    $pagePayload = [];
                    foreach ($pageAggregates as $pageKey => $agg) {
                        $matchedArticle = $articlesByHash->get($agg['page_url_hash']);
                        $avgPos = $this->finalizePosition($agg);
                        $ctr = $agg['impressions'] > 0 ? $agg['clicks'] / $agg['impressions'] : 0.0;

                        if (isset($existingPageLookup[$pageKey])) {
                            $rowsUpdated++;
                        } else {
                            $rowsSaved++;
                        }

                        $pagePayload[] = [
                            'connection_id' => $connection->id,
                            'sync_history_id' => $history->id,
                            'property_hash' => $propertyHash,
                            'search_type' => $searchType,
                            'device' => $device,
                            'country_code' => $countryCode,
                            'query' => $agg['query'],
                            'query_hash' => $agg['query_hash'],
                            'page_url' => $agg['page_url'],
                            'page_url_hash' => $agg['page_url_hash'],
                            'article_id' => $matchedArticle?->id,
                            'page_title' => $matchedArticle?->title ? mb_substr((string) $matchedArticle->title, 0, 500) : null,
                            'data_date' => $agg['data_date'],
                            'clicks' => $agg['clicks'],
                            'impressions' => $agg['impressions'],
                            'ctr' => $ctr,
                            'avg_position' => $avgPos,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    foreach (array_chunk($pagePayload, 500) as $chunk) {
                        KeywordPageMetric::query()->upsert(
                            $chunk,
                            ['connection_id', 'property_hash', 'search_type', 'device', 'country_code', 'query_hash', 'page_url_hash', 'data_date'],
                            ['sync_history_id', 'page_url', 'article_id', 'page_title', 'clicks', 'impressions', 'ctr', 'avg_position', 'updated_at']
                        );
                    }
                }

                $deviceAudit[$device] = [
                    'country_code' => $countryCode,
                    'keyword_query' => $keywordQueryResult !== null ? [
                        'dimensions' => ['query', 'date'],
                        'requests_count' => $keywordQueryResult['requests_count'],
                        'rows_per_request' => $keywordQueryResult['rows_per_request'],
                        'rows_received' => count($keywordQueryResult['rows']),
                        'completed' => $keywordQueryResult['completed'],
                    ] : null,
                    'page_query' => $pageQueryResult !== null ? [
                        'dimensions' => ['query', 'page', 'date'],
                        'requests_count' => $pageQueryResult['requests_count'],
                        'rows_per_request' => $pageQueryResult['rows_per_request'],
                        'rows_received' => count($pageQueryResult['rows']),
                        'completed' => $pageQueryResult['completed'],
                    ] : null,
                ];
            }

            $durationMs = (int) round((microtime(true) - $startedAtMicro) * 1000);

            $history->update([
                'status' => SyncStatus::Completed,
                'latest_data_date' => $latestDataDate,
                'rows_received' => $totalReceived,
                'requests_count' => $totalRequests,
                'rows_saved' => $rowsSaved,
                'rows_updated' => $rowsUpdated,
                'duplicates_prevented' => $rowsUpdated + $inBatchDuplicates,
                'fetch_completed' => $fetchCompleted,
                'duration_ms' => $durationMs,
                'keywords_processed' => count($uniqueQueryHashes),
                'pages_processed' => count($uniquePageHashes),
                'audit_metadata' => [
                    'sync_scope' => $syncScope,
                    'search_type' => $searchType,
                    'country_code' => $countryCode,
                    'devices_synced' => $targetDevices,
                    'data_state' => GscDataState::Final->value,
                    'devices' => $deviceAudit,
                ],
                'finished_at' => now(),
            ]);

            return $history->fresh();
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, true>
     */
    private function loadExistingDailyKeys(
        int $connectionId,
        string $propertyHash,
        string $searchType,
        string $device,
        string $countryCode,
        string $startDate,
        string $endDate,
    ): array {
        $rows = KeywordDailyMetric::query()
            ->where('connection_id', $connectionId)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $device)
            ->where('country_code', $countryCode)
            ->whereDate('data_date', '>=', $startDate)
            ->whereDate('data_date', '<=', $endDate)
            ->get(['query_hash', 'data_date']);

        $lookup = [];
        foreach ($rows as $row) {
            $lookup["{$row->query_hash}|{$row->data_date->toDateString()}"] = true;
        }

        return $lookup;
    }

    /**
     * @return array<string, true>
     */
    private function loadExistingPageKeys(
        int $connectionId,
        string $propertyHash,
        string $searchType,
        string $device,
        string $countryCode,
        string $startDate,
        string $endDate,
    ): array {
        $rows = KeywordPageMetric::query()
            ->where('connection_id', $connectionId)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $device)
            ->where('country_code', $countryCode)
            ->whereDate('data_date', '>=', $startDate)
            ->whereDate('data_date', '<=', $endDate)
            ->get(['query_hash', 'page_url_hash', 'data_date']);

        $lookup = [];
        foreach ($rows as $row) {
            $lookup["{$row->query_hash}|{$row->page_url_hash}|{$row->data_date->toDateString()}"] = true;
        }

        return $lookup;
    }

    /**
     * @param  array<string, mixed>  $bucket
     */
    private function accumulateMetric(array &$bucket, int $clicks, int $impressions, ?float $position): void
    {
        $bucket['clicks'] += $clicks;
        $bucket['impressions'] += $impressions;

        if ($position !== null && $position > 0.0) {
            if ($impressions > 0) {
                $bucket['weighted_pos_sum'] += $position * $impressions;
                $bucket['weighted_impressions'] += $impressions;
            }
            $bucket['unweighted_pos_sum'] += $position;
            $bucket['unweighted_count']++;
        }
    }

    /**
     * @param  array<string, mixed>  $bucket
     */
    private function finalizePosition(array $bucket): ?float
    {
        if ($bucket['weighted_impressions'] > 0) {
            return round($bucket['weighted_pos_sum'] / $bucket['weighted_impressions'], 4);
        }

        if ($bucket['unweighted_count'] > 0) {
            return round($bucket['unweighted_pos_sum'] / $bucket['unweighted_count'], 4);
        }

        return null;
    }

    private function hashPageUrl(string $rawUrl): string
    {
        try {
            $normalized = $this->urlNormalizer->normalize($rawUrl);

            return Article::hashNormalizedUrl($normalized);
        } catch (InvalidArgumentException) {
            return hash('sha256', trim($rawUrl));
        }
    }
}
