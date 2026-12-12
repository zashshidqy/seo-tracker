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
            'sync_type' => $normalizedType,
            'status' => SyncStatus::Queued,
            'start_date' => $resolvedStart,
            'end_date' => $resolvedEnd,
            'rows_received' => 0,
            'keywords_processed' => 0,
            'pages_processed' => 0,
        ]);

        $this->activityLogger->log(
            action: 'keyword_monitor.sync_requested',
            actor: $actor,
            subject: $history,
            metadata: [
                'sync_type' => $normalizedType,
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
     * Execute GSC query (`query`, `page`, `date`) and idempotently upsert daily & page metrics.
     * Never deletes existing historical metrics when the latest sync fails.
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

        try {
            $history->update([
                'status' => SyncStatus::Running,
                'started_at' => now(),
                'error_code' => null,
                'error_message' => null,
            ]);

            $startDate = $history->start_date?->toDateString() ?? now('America/Los_Angeles')->subDays(self::DEFAULT_WINDOW_DAYS + 1)->toDateString();
            $endDate = $history->end_date?->toDateString() ?? now('America/Los_Angeles')->subDays(2)->toDateString();

            try {
                $rows = $this->analyticsClient->queryAll(
                    connection: $connection,
                    propertyUrl: $history->property_url,
                    reportType: GscReportType::Web,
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
                    'finished_at' => now(),
                ]);

                return $history->fresh();
            }

            $propertyHash = GscPerformanceRow::hashProperty($history->property_url);
            $now = now();

            $pageAggregates = [];
            $dailyAggregates = [];
            $uniqueQueryHashes = [];
            $uniquePageHashes = [];
            $latestDataDate = null;

            foreach ($rows as $row) {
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

                if ($latestDataDate === null || $dataDate > $latestDataDate) {
                    $latestDataDate = $dataDate;
                }

                // Aggregate per (query, page, date) in case normalized page URLs collapse trailing slash variants
                $pageKey = "{$queryHash}|{$pageUrlHash}|{$dataDate}";
                if (! isset($pageAggregates[$pageKey])) {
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

                // Aggregate per (query, date) using impression-weighted average position
                $dailyKey = "{$queryHash}|{$dataDate}";
                if (! isset($dailyAggregates[$dailyKey])) {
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

            // Batch match local Articles by normalized_url_hash (ZERO N+1)
            $articlesByHash = $uniquePageHashes !== []
                ? Article::withTrashed()
                    ->whereIn('normalized_url_hash', array_keys($uniquePageHashes))
                    ->get(['id', 'title', 'normalized_url_hash'])
                    ->keyBy('normalized_url_hash')
                : collect();

            $pagePayload = [];
            foreach ($pageAggregates as $agg) {
                $matchedArticle = $articlesByHash->get($agg['page_url_hash']);
                $avgPos = $this->finalizePosition($agg);
                $ctr = $agg['impressions'] > 0 ? $agg['clicks'] / $agg['impressions'] : 0.0;

                $pagePayload[] = [
                    'connection_id' => $connection->id,
                    'sync_history_id' => $history->id,
                    'property_hash' => $propertyHash,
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

            $dailyPayload = [];
            foreach ($dailyAggregates as $agg) {
                $avgPos = $this->finalizePosition($agg);
                $ctr = $agg['impressions'] > 0 ? $agg['clicks'] / $agg['impressions'] : 0.0;

                $dailyPayload[] = [
                    'connection_id' => $connection->id,
                    'sync_history_id' => $history->id,
                    'property_hash' => $propertyHash,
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

            foreach (array_chunk($pagePayload, 500) as $chunk) {
                KeywordPageMetric::query()->upsert(
                    $chunk,
                    ['connection_id', 'property_hash', 'query_hash', 'page_url_hash', 'data_date'],
                    ['sync_history_id', 'page_url', 'article_id', 'page_title', 'clicks', 'impressions', 'ctr', 'avg_position', 'updated_at']
                );
            }

            foreach (array_chunk($dailyPayload, 500) as $chunk) {
                KeywordDailyMetric::query()->upsert(
                    $chunk,
                    ['connection_id', 'property_hash', 'query_hash', 'data_date'],
                    ['sync_history_id', 'query', 'clicks', 'impressions', 'ctr', 'avg_position', 'updated_at']
                );
            }

            $history->update([
                'status' => SyncStatus::Completed,
                'latest_data_date' => $latestDataDate,
                'rows_received' => count($rows),
                'keywords_processed' => count($uniqueQueryHashes),
                'pages_processed' => count($uniquePageHashes),
                'finished_at' => now(),
            ]);

            return $history->fresh();
        } finally {
            $lock->release();
        }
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
