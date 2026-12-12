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

    public function __construct(
        private readonly GscSearchAnalyticsClient $analyticsClient,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Request a manual or automatic Keyword Monitor sync via queue (or sync mode).
     * Deduplicates concurrent pending/running requests cleanly.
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
    ): array {
        $normalizedType = $syncType === 'automatic' ? 'automatic' : 'manual';

        $existingPending = KeywordSyncHistory::query()
            ->where('connection_id', $connection->id)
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

        $history = KeywordSyncHistory::query()->create([
            'connection_id' => $connection->id,
            'triggered_by' => $actor?->id,
            'property_url' => (string) $connection->property_url,
            'search_type' => $reportType->value,
            'dimensions_used' => [['query', 'date'], ['query', 'page', 'date']],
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
     * Execute TWO separate GSC queries so website-level keyword metrics and article/page-level
     * metrics are NEVER mixed:
     * 1. Keyword-level (`['query', 'date']`) -> `keyword_daily_metrics` (true property-level metrics)
     * 2. Page-level (`['query', 'page', 'date']`) -> `keyword_page_metrics` (article-level mapping)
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

        $lock = Cache::lock("keyword-monitor-sync:{$connection->id}", self::LOCK_TTL_SECONDS);
        if (! $lock->get()) {
            $history->update([
                'status' => SyncStatus::Failed,
                'error_code' => 'SYNC_ALREADY_IN_PROGRESS',
                'error_message' => 'Sinkronisasi Keyword Monitor lain sedang berjalan. Tunggu hingga selesai sebelum memulai ulang.',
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

            try {
                // 1. Property/Website-level keyword performance (`query`, `date`)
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
                );

                // 2. Article/Page-level keyword performance (`query`, `page`, `date`)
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
                );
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

            $propertyHash = GscPerformanceRow::hashProperty($history->property_url);
            $now = now();

            $dailyAggregates = [];
            $pageAggregates = [];
            $uniqueQueryHashes = [];
            $uniquePageHashes = [];
            $latestDataDate = null;
            $inBatchDuplicates = 0;

            // Parse Query A: Website/Keyword-level (`keys[0] = query`, `keys[1] = date`)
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

            // Parse Query B: Article/Page-level (`keys[0] = query`, `keys[1] = page`, `keys[2] = date`)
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

                $uniquePageHashes[$pageUrlHash] = true;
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

            // Determine existing keys in range to accurately report inserted vs updated audit counts
            $existingDailyLookup = $this->loadExistingDailyKeys($connection->id, $propertyHash, $searchType, $startDate, $endDate);
            $existingPageLookup = $this->loadExistingPageKeys($connection->id, $propertyHash, $searchType, $startDate, $endDate);

            // Batch match local Articles strictly by normalized_url_hash (never by title or fallback)
            $articlesByHash = $uniquePageHashes !== []
                ? Article::withTrashed()
                    ->whereIn('normalized_url_hash', array_keys($uniquePageHashes))
                    ->get(['id', 'title', 'normalized_url_hash'])
                    ->keyBy('normalized_url_hash')
                : collect();

            $rowsSaved = 0;
            $rowsUpdated = 0;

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

            foreach (array_chunk($dailyPayload, 500) as $chunk) {
                KeywordDailyMetric::query()->upsert(
                    $chunk,
                    ['connection_id', 'property_hash', 'search_type', 'query_hash', 'data_date'],
                    ['sync_history_id', 'query', 'clicks', 'impressions', 'ctr', 'avg_position', 'updated_at']
                );
            }

            foreach (array_chunk($pagePayload, 500) as $chunk) {
                KeywordPageMetric::query()->upsert(
                    $chunk,
                    ['connection_id', 'property_hash', 'search_type', 'query_hash', 'page_url_hash', 'data_date'],
                    ['sync_history_id', 'page_url', 'article_id', 'page_title', 'clicks', 'impressions', 'ctr', 'avg_position', 'updated_at']
                );
            }

            $totalReceived = count($keywordQueryResult['rows']) + count($pageQueryResult['rows']);
            $totalRequests = $keywordQueryResult['requests_count'] + $pageQueryResult['requests_count'];
            $fetchCompleted = $keywordQueryResult['completed'] && $pageQueryResult['completed'];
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
                    'search_type' => $searchType,
                    'data_state' => GscDataState::Final->value,
                    'keyword_query' => [
                        'dimensions' => ['query', 'date'],
                        'requests_count' => $keywordQueryResult['requests_count'],
                        'rows_per_request' => $keywordQueryResult['rows_per_request'],
                        'rows_received' => count($keywordQueryResult['rows']),
                        'completed' => $keywordQueryResult['completed'],
                    ],
                    'page_query' => [
                        'dimensions' => ['query', 'page', 'date'],
                        'requests_count' => $pageQueryResult['requests_count'],
                        'rows_per_request' => $pageQueryResult['rows_per_request'],
                        'rows_received' => count($pageQueryResult['rows']),
                        'completed' => $pageQueryResult['completed'],
                    ],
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
        string $startDate,
        string $endDate,
    ): array {
        $rows = KeywordDailyMetric::query()
            ->where('connection_id', $connectionId)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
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
        string $startDate,
        string $endDate,
    ): array {
        $rows = KeywordPageMetric::query()
            ->where('connection_id', $connectionId)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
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
