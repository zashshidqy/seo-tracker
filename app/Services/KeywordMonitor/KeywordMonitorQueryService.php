<?php

namespace App\Services\KeywordMonitor;

use App\Enums\SyncStatus;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\KeywordDailyMetric;
use App\Models\KeywordPageMetric;
use App\Models\KeywordSyncHistory;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class KeywordMonitorQueryService
{
    public const VALID_DEVICES = ['desktop', 'mobile', 'all'];

    public const VALID_COUNTRIES = ['ID', 'all'];

    public const VALID_RANGE_FILTERS = ['range_1_10', 'range_11_20', 'range_21_30', 'range_gt_30'];

    public const VALID_SORTS = ['impressions_desc', 'clicks_desc', 'ctr_desc', 'position_asc', 'position_desc', 'keyword_asc'];

    /**
     * Build GSC-only website/query-level overview dataset, statistics, sync metadata,
     * and paginated keyword rows strictly separated by device and country.
     *
     * @return array<string, mixed>
     */
    public function getOverview(
        ?GscConnection $connection,
        ?string $startDate = null,
        ?string $endDate = null,
        string $search = '',
        string $rangeFilter = '',
        string $sort = 'impressions_desc',
        int $perPage = 20,
        int $currentPage = 1,
        string $path = '/keywords',
        array $queryParams = [],
        string $searchType = 'web',
        string $device = 'desktop',
        string $countryCode = 'ID',
    ): array {
        $normalizedDevice = in_array(strtolower(trim($device)), self::VALID_DEVICES, true)
            ? strtolower(trim($device))
            : 'desktop';
        $normalizedCountry = strtoupper(trim($countryCode)) === 'ID' ? 'ID' : 'all';

        $emptyStats = [
            'total_keywords' => 0,
            'total_clicks' => 0,
            'total_impressions' => 0,
            'avg_ctr' => 0.0,
            'avg_position' => null,
            'range_1_10' => 0,
            'range_11_20' => 0,
            'range_21_30' => 0,
            'range_gt_30' => 0,
        ];

        $emptyPaginator = new LengthAwarePaginator([], 0, $perPage, max(1, $currentPage), [
            'path' => $path,
            'query' => $queryParams,
        ]);

        if ($connection === null || ! $connection->isConnected() || blank($connection->property_url)) {
            return [
                'connected' => false,
                'property_url' => null,
                'device' => $normalizedDevice,
                'device_label' => self::deviceLabel($normalizedDevice),
                'country_code' => $normalizedCountry,
                'country_label' => self::countryLabel($normalizedCountry),
                'stats' => $emptyStats,
                'keywords' => $emptyPaginator,
                'latest_sync' => null,
                'active_sync' => null,
                'recent_syncs' => collect(),
                'latest_data_date' => null,
                'active_start_date' => null,
                'active_end_date' => null,
                'previous_start_date' => null,
                'previous_end_date' => null,
                'has_data' => false,
            ];
        }

        $propertyUrl = (string) $connection->property_url;
        $propertyHash = GscPerformanceRow::hashProperty($propertyUrl);

        $recentSyncs = KeywordSyncHistory::query()
            ->where('connection_id', $connection->id)
            ->whereIn('sync_scope', [KeywordMonitorSyncService::SCOPE_KEYWORD_MONITOR, KeywordMonitorSyncService::SCOPE_ALL])
            ->latest('id')
            ->limit(10)
            ->get();

        $latestSync = $recentSyncs->first();
        $activeSync = $recentSyncs->first(
            static fn (KeywordSyncHistory $run): bool => in_array($run->status, [SyncStatus::Queued, SyncStatus::Running], true)
        );

        $latestDataDate = KeywordDailyMetric::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $normalizedDevice)
            ->where('country_code', $normalizedCountry)
            ->max('data_date');

        if ($latestDataDate === null) {
            return [
                'connected' => true,
                'property_url' => $propertyUrl,
                'device' => $normalizedDevice,
                'device_label' => self::deviceLabel($normalizedDevice),
                'country_code' => $normalizedCountry,
                'country_label' => self::countryLabel($normalizedCountry),
                'stats' => $emptyStats,
                'keywords' => $emptyPaginator,
                'latest_sync' => $latestSync,
                'active_sync' => $activeSync,
                'recent_syncs' => $recentSyncs,
                'latest_data_date' => null,
                'active_start_date' => $startDate,
                'active_end_date' => $endDate,
                'previous_start_date' => null,
                'previous_end_date' => null,
                'has_data' => false,
            ];
        }

        [$activeStart, $activeEnd, $prevStart, $prevEnd] = $this->resolvePeriods(
            substr((string) $latestDataDate, 0, 10),
            $startDate,
            $endDate
        );

        $currentAggregated = $this->aggregateQueriesForRange(
            $connection->id,
            $propertyHash,
            $searchType,
            $normalizedDevice,
            $normalizedCountry,
            $activeStart,
            $activeEnd
        );

        $previousPeriodHasData = KeywordDailyMetric::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $normalizedDevice)
            ->where('country_code', $normalizedCountry)
            ->whereDate('data_date', '>=', $prevStart)
            ->whereDate('data_date', '<=', $prevEnd)
            ->exists();

        $previousAggregated = $previousPeriodHasData
            ? $this->aggregateQueriesForRange(
                $connection->id,
                $propertyHash,
                $searchType,
                $normalizedDevice,
                $normalizedCountry,
                $prevStart,
                $prevEnd
            )->keyBy('query_hash')
            : collect();

        $stats = $emptyStats;
        $weightedPosSum = 0.0;
        $weightedPosImpressions = 0;
        $enriched = [];

        foreach ($currentAggregated as $row) {
            $positionMeta = KeywordRankingFormatter::formatPosition($row['avg_position']);

            $stats['total_keywords']++;
            $stats['total_clicks'] += (int) $row['clicks'];
            $stats['total_impressions'] += (int) $row['impressions'];

            if ($row['avg_position'] !== null && $row['impressions'] > 0) {
                $weightedPosSum += (float) $row['avg_position'] * (int) $row['impressions'];
                $weightedPosImpressions += (int) $row['impressions'];
            }

            if ($positionMeta['range_bucket'] === 'range_1_10') {
                $stats['range_1_10']++;
            } elseif ($positionMeta['range_bucket'] === 'range_11_20') {
                $stats['range_11_20']++;
            } elseif ($positionMeta['range_bucket'] === 'range_21_30') {
                $stats['range_21_30']++;
            } elseif ($positionMeta['range_bucket'] === 'range_gt_30') {
                $stats['range_gt_30']++;
            }

            $prevRow = $previousAggregated->get($row['query_hash']);
            $change = KeywordRankingFormatter::comparePosition(
                $row['avg_position'],
                $prevRow !== null ? $prevRow['avg_position'] : null,
                $previousPeriodHasData
            );

            $enriched[] = [
                'query' => $row['query'],
                'query_hash' => $row['query_hash'],
                'clicks' => $row['clicks'],
                'impressions' => $row['impressions'],
                'ctr' => $row['ctr'],
                'avg_position' => $row['avg_position'],
                'position_meta' => $positionMeta,
                'ranking' => $positionMeta,
                'change' => $change,
                'last_data_date' => $row['last_data_date'],
            ];
        }

        $stats['avg_ctr'] = $stats['total_impressions'] > 0
            ? $stats['total_clicks'] / $stats['total_impressions']
            : 0.0;
        $stats['avg_position'] = $weightedPosImpressions > 0
            ? $weightedPosSum / $weightedPosImpressions
            : null;

        // Filter by search and average position range (strictly labeled as range, NEVER actual Google page)
        $filtered = array_values(array_filter($enriched, static function (array $item) use ($search, $rangeFilter): bool {
            if ($search !== '' && mb_stripos($item['query'], $search, 0, 'UTF-8') === false) {
                return false;
            }

            if ($rangeFilter !== '' && $item['position_meta']['range_bucket'] !== $rangeFilter) {
                return false;
            }

            return true;
        }));

        // Apply sorting
        $effectiveSort = in_array($sort, self::VALID_SORTS, true) ? $sort : 'impressions_desc';
        usort($filtered, static function (array $a, array $b) use ($effectiveSort): int {
            if ($effectiveSort === 'position_asc' || $effectiveSort === 'position_desc') {
                $posA = $a['avg_position'];
                $posB = $b['avg_position'];
                if ($posA === null && $posB === null) {
                    return $b['impressions'] <=> $a['impressions'];
                }
                if ($posA === null) {
                    return 1;
                }
                if ($posB === null) {
                    return -1;
                }

                return $effectiveSort === 'position_asc'
                    ? (($posA <=> $posB) ?: ($b['impressions'] <=> $a['impressions']))
                    : (($posB <=> $posA) ?: ($b['impressions'] <=> $a['impressions']));
            }

            return match ($effectiveSort) {
                'clicks_desc' => ($b['clicks'] <=> $a['clicks'])
                    ?: ($b['impressions'] <=> $a['impressions']),
                'ctr_desc' => ($b['ctr'] <=> $a['ctr'])
                    ?: ($b['impressions'] <=> $a['impressions']),
                'keyword_asc' => strcasecmp((string) $a['query'], (string) $b['query']),
                default => ($b['impressions'] <=> $a['impressions'])
                    ?: ($b['clicks'] <=> $a['clicks']),
            };
        });

        $totalFiltered = count($filtered);
        $safePage = max(1, $currentPage);
        $slice = array_slice($filtered, ($safePage - 1) * $perPage, $perPage);

        // Attach matching GSC pages for visible rows (strictly same device & country)
        $visibleHashes = array_column($slice, 'query_hash');
        $pagesByQuery = $this->fetchPagesForQueries(
            $connection->id,
            $propertyHash,
            $searchType,
            $normalizedDevice,
            $normalizedCountry,
            $visibleHashes,
            $activeStart,
            $activeEnd
        );

        foreach ($slice as &$item) {
            $pages = $pagesByQuery[$item['query_hash']] ?? [];
            $item['pages'] = $pages;
            $item['articles_count'] = count($pages);
            $item['primary_page'] = $pages[0] ?? null;
        }
        unset($item);

        $paginator = new LengthAwarePaginator(
            $slice,
            $totalFiltered,
            $perPage,
            $safePage,
            [
                'path' => $path,
                'query' => $queryParams,
            ]
        );

        return [
            'connected' => true,
            'property_url' => $propertyUrl,
            'device' => $normalizedDevice,
            'device_label' => self::deviceLabel($normalizedDevice),
            'country_code' => $normalizedCountry,
            'country_label' => self::countryLabel($normalizedCountry),
            'stats' => $stats,
            'keywords' => $paginator,
            'latest_sync' => $latestSync,
            'active_sync' => $activeSync,
            'recent_syncs' => $recentSyncs,
            'latest_data_date' => substr((string) $latestDataDate, 0, 10),
            'active_start_date' => $activeStart,
            'active_end_date' => $activeEnd,
            'previous_start_date' => $prevStart,
            'previous_end_date' => $prevEnd,
            'has_data' => $stats['total_keywords'] > 0,
        ];
    }

    /**
     * Build detail view data for a single GSC keyword (trend + ALL matching GSC URLs)
     * strictly scoped by device and country.
     *
     * @return array<string, mixed>|null
     */
    public function getKeywordDetail(
        GscConnection $connection,
        string $queryHash,
        ?string $startDate = null,
        ?string $endDate = null,
        string $searchType = 'web',
        string $device = 'desktop',
        string $countryCode = 'ID',
    ): ?array {
        $normalizedDevice = in_array(strtolower(trim($device)), self::VALID_DEVICES, true)
            ? strtolower(trim($device))
            : 'desktop';
        $normalizedCountry = strtoupper(trim($countryCode)) === 'ID' ? 'ID' : 'all';

        $propertyUrl = (string) $connection->property_url;
        $propertyHash = GscPerformanceRow::hashProperty($propertyUrl);

        $latestDateForQuery = KeywordDailyMetric::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $normalizedDevice)
            ->where('country_code', $normalizedCountry)
            ->where('query_hash', $queryHash)
            ->max('data_date');

        if ($latestDateForQuery === null) {
            return null;
        }

        $globalLatestDate = KeywordDailyMetric::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $normalizedDevice)
            ->where('country_code', $normalizedCountry)
            ->max('data_date') ?? $latestDateForQuery;

        [$activeStart, $activeEnd, $prevStart, $prevEnd] = $this->resolvePeriods(
            substr((string) $globalLatestDate, 0, 10),
            $startDate,
            $endDate
        );

        $dailyRows = KeywordDailyMetric::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $normalizedDevice)
            ->where('country_code', $normalizedCountry)
            ->where('query_hash', $queryHash)
            ->whereDate('data_date', '>=', $activeStart)
            ->whereDate('data_date', '<=', $activeEnd)
            ->orderBy('data_date')
            ->get();

        if ($dailyRows->isEmpty()) {
            $dailyRows = KeywordDailyMetric::query()
                ->where('connection_id', $connection->id)
                ->where('property_hash', $propertyHash)
                ->where('search_type', $searchType)
                ->where('device', $normalizedDevice)
                ->where('country_code', $normalizedCountry)
                ->where('query_hash', $queryHash)
                ->orderBy('data_date')
                ->limit(30)
                ->get();

            if ($dailyRows->isEmpty()) {
                return null;
            }

            $activeStart = $dailyRows->first()->data_date->toDateString();
            $activeEnd = $dailyRows->last()->data_date->toDateString();
            $days = CarbonImmutable::parse($activeStart)->diffInDays(CarbonImmutable::parse($activeEnd)) + 1;
            $prevEnd = CarbonImmutable::parse($activeStart)->subDay()->toDateString();
            $prevStart = CarbonImmutable::parse($prevEnd)->subDays(max(0, $days - 1))->toDateString();
        }

        $queryText = (string) $dailyRows->last()->query;
        $summary = $this->aggregateCollection($dailyRows);

        $previousPeriodHasData = KeywordDailyMetric::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $normalizedDevice)
            ->where('country_code', $normalizedCountry)
            ->whereDate('data_date', '>=', $prevStart)
            ->whereDate('data_date', '<=', $prevEnd)
            ->exists();

        $prevRows = $previousPeriodHasData
            ? KeywordDailyMetric::query()
                ->where('connection_id', $connection->id)
                ->where('property_hash', $propertyHash)
                ->where('search_type', $searchType)
                ->where('device', $normalizedDevice)
                ->where('country_code', $normalizedCountry)
                ->where('query_hash', $queryHash)
                ->whereDate('data_date', '>=', $prevStart)
                ->whereDate('data_date', '<=', $prevEnd)
                ->get()
            : collect();

        $prevSummary = $prevRows->isNotEmpty() ? $this->aggregateCollection($prevRows) : null;
        $positionMeta = KeywordRankingFormatter::formatPosition($summary['avg_position']);
        $change = KeywordRankingFormatter::comparePosition(
            $summary['avg_position'],
            $prevSummary['avg_position'] ?? null,
            $previousPeriodHasData
        );

        $pagesMap = $this->fetchPagesForQueries(
            $connection->id,
            $propertyHash,
            $searchType,
            $normalizedDevice,
            $normalizedCountry,
            [$queryHash],
            $activeStart,
            $activeEnd
        );
        $pages = $pagesMap[$queryHash] ?? [];

        $trend = [
            'labels' => [],
            'positions' => [],
            'clicks' => [],
            'impressions' => [],
            'rows' => [],
        ];

        foreach ($dailyRows as $day) {
            $dateStr = $day->data_date->toDateString();
            $dayPos = $day->avg_position !== null ? (float) $day->avg_position : null;
            $trend['labels'][] = $dateStr;
            $trend['positions'][] = $dayPos !== null ? round($dayPos, 2) : null;
            $trend['clicks'][] = (int) $day->clicks;
            $trend['impressions'][] = (int) $day->impressions;
            $trend['rows'][] = [
                'date' => $dateStr,
                'clicks' => (int) $day->clicks,
                'impressions' => (int) $day->impressions,
                'ctr' => (float) $day->ctr,
                'avg_position' => $dayPos,
                'position_meta' => KeywordRankingFormatter::formatPosition($dayPos),
            ];
        }

        return [
            'query' => $queryText,
            'query_hash' => $queryHash,
            'property_url' => $propertyUrl,
            'device' => $normalizedDevice,
            'device_label' => self::deviceLabel($normalizedDevice),
            'country_code' => $normalizedCountry,
            'country_label' => self::countryLabel($normalizedCountry),
            'clicks' => $summary['clicks'],
            'impressions' => $summary['impressions'],
            'ctr' => $summary['ctr'],
            'avg_position' => $summary['avg_position'],
            'position_meta' => $positionMeta,
            'ranking' => $positionMeta,
            'change' => $change,
            'last_data_date' => $dailyRows->last()->data_date->toDateString(),
            'active_start_date' => $activeStart,
            'active_end_date' => $activeEnd,
            'previous_start_date' => $prevStart,
            'previous_end_date' => $prevEnd,
            'pages' => $pages,
            'trend' => $trend,
        ];
    }

    public static function deviceLabel(string $device): string
    {
        return match ($device) {
            'desktop' => 'Desktop',
            'mobile' => 'Mobile',
            default => 'Semua Perangkat',
        };
    }

    public static function countryLabel(string $countryCode): string
    {
        return strtoupper($countryCode) === 'ID' ? 'Indonesia (ID)' : 'Semua Negara';
    }

    /**
     * Resolve current and immediately preceding equal-length non-overlapping comparison windows.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function resolvePeriods(string $latestDataDate, ?string $startDate, ?string $endDate): array
    {
        $end = $endDate !== null && $endDate !== ''
            ? CarbonImmutable::parse($endDate)
            : CarbonImmutable::parse($latestDataDate);

        $start = $startDate !== null && $startDate !== ''
            ? CarbonImmutable::parse($startDate)
            : $end->subDays(6);

        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        $windowDays = (int) $start->diffInDays($end) + 1;
        $prevEnd = $start->subDay();
        $prevStart = $prevEnd->subDays(max(0, $windowDays - 1));

        return [
            $start->toDateString(),
            $end->toDateString(),
            $prevStart->toDateString(),
            $prevEnd->toDateString(),
        ];
    }

    /**
     * Aggregate daily metrics per query using impression-weighted average position.
     *
     * @return Collection<int, array{
     *     query: string,
     *     query_hash: string,
     *     clicks: int,
     *     impressions: int,
     *     ctr: float,
     *     avg_position: ?float,
     *     last_data_date: string
     * }>
     */
    private function aggregateQueriesForRange(
        int $connectionId,
        string $propertyHash,
        string $searchType,
        string $device,
        string $countryCode,
        string $startDate,
        string $endDate,
    ): Collection {
        $rows = KeywordDailyMetric::query()
            ->where('connection_id', $connectionId)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $device)
            ->where('country_code', $countryCode)
            ->whereDate('data_date', '>=', $startDate)
            ->whereDate('data_date', '<=', $endDate)
            ->get(['query', 'query_hash', 'data_date', 'clicks', 'impressions', 'avg_position']);

        $grouped = [];
        foreach ($rows as $row) {
            $hash = (string) $row->query_hash;
            if (! isset($grouped[$hash])) {
                $grouped[$hash] = [
                    'query' => (string) $row->query,
                    'query_hash' => $hash,
                    'clicks' => 0,
                    'impressions' => 0,
                    'weighted_pos_sum' => 0.0,
                    'weighted_impressions' => 0,
                    'unweighted_pos_sum' => 0.0,
                    'unweighted_count' => 0,
                    'last_data_date' => $row->data_date->toDateString(),
                ];
            }

            $clicks = (int) $row->clicks;
            $impressions = (int) $row->impressions;
            $grouped[$hash]['clicks'] += $clicks;
            $grouped[$hash]['impressions'] += $impressions;

            if ($row->avg_position !== null) {
                $pos = (float) $row->avg_position;
                if ($impressions > 0) {
                    $grouped[$hash]['weighted_pos_sum'] += $pos * $impressions;
                    $grouped[$hash]['weighted_impressions'] += $impressions;
                }
                $grouped[$hash]['unweighted_pos_sum'] += $pos;
                $grouped[$hash]['unweighted_count']++;
            }

            $dateStr = $row->data_date->toDateString();
            if ($dateStr > $grouped[$hash]['last_data_date']) {
                $grouped[$hash]['last_data_date'] = $dateStr;
            }
        }

        return collect($grouped)->values()->map(static function (array $item): array {
            $avgPos = null;
            if ($item['weighted_impressions'] > 0) {
                $avgPos = $item['weighted_pos_sum'] / $item['weighted_impressions'];
            } elseif ($item['unweighted_count'] > 0) {
                $avgPos = $item['unweighted_pos_sum'] / $item['unweighted_count'];
            }

            $ctr = $item['impressions'] > 0 ? $item['clicks'] / $item['impressions'] : 0.0;

            return [
                'query' => $item['query'],
                'query_hash' => $item['query_hash'],
                'clicks' => $item['clicks'],
                'impressions' => $item['impressions'],
                'ctr' => $ctr,
                'avg_position' => $avgPos,
                'last_data_date' => $item['last_data_date'],
            ];
        });
    }

    /**
     * Batch-load and aggregate all page URLs per query hash without N+1 queries,
     * strictly within the same device and country.
     *
     * @param  list<string>  $queryHashes
     * @return array<string, list<array<string, mixed>>>
     */
    private function fetchPagesForQueries(
        int $connectionId,
        string $propertyHash,
        string $searchType,
        string $device,
        string $countryCode,
        array $queryHashes,
        string $startDate,
        string $endDate,
    ): array {
        if ($queryHashes === []) {
            return [];
        }

        $rows = KeywordPageMetric::query()
            ->with('article:id,title,url,normalized_url')
            ->where('connection_id', $connectionId)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $device)
            ->where('country_code', $countryCode)
            ->whereIn('query_hash', $queryHashes)
            ->whereDate('data_date', '>=', $startDate)
            ->whereDate('data_date', '<=', $endDate)
            ->get();

        $grouped = [];

        foreach ($rows as $row) {
            $qHash = (string) $row->query_hash;
            $pHash = (string) $row->page_url_hash;

            if (! isset($grouped[$qHash][$pHash])) {
                $grouped[$qHash][$pHash] = [
                    'page_url' => (string) $row->page_url,
                    'page_url_hash' => $pHash,
                    'article_id' => $row->article_id,
                    'page_title' => $row->article?->title ?: $row->page_title,
                    'clicks' => 0,
                    'impressions' => 0,
                    'weighted_pos_sum' => 0.0,
                    'weighted_impressions' => 0,
                    'unweighted_pos_sum' => 0.0,
                    'unweighted_count' => 0,
                    'last_data_date' => $row->data_date->toDateString(),
                ];
            }

            $clicks = (int) $row->clicks;
            $impressions = (int) $row->impressions;
            $grouped[$qHash][$pHash]['clicks'] += $clicks;
            $grouped[$qHash][$pHash]['impressions'] += $impressions;

            if ($row->avg_position !== null) {
                $pos = (float) $row->avg_position;
                if ($impressions > 0) {
                    $grouped[$qHash][$pHash]['weighted_pos_sum'] += $pos * $impressions;
                    $grouped[$qHash][$pHash]['weighted_impressions'] += $impressions;
                }
                $grouped[$qHash][$pHash]['unweighted_pos_sum'] += $pos;
                $grouped[$qHash][$pHash]['unweighted_count']++;
            }

            if ($grouped[$qHash][$pHash]['page_title'] === null && filled($row->article?->title ?: $row->page_title)) {
                $grouped[$qHash][$pHash]['page_title'] = $row->article?->title ?: $row->page_title;
            }

            $dateStr = $row->data_date->toDateString();
            if ($dateStr > $grouped[$qHash][$pHash]['last_data_date']) {
                $grouped[$qHash][$pHash]['last_data_date'] = $dateStr;
            }
        }

        $result = [];
        foreach ($grouped as $qHash => $pagesByUrl) {
            $list = [];
            foreach ($pagesByUrl as $p) {
                $avgPos = null;
                if ($p['weighted_impressions'] > 0) {
                    $avgPos = $p['weighted_pos_sum'] / $p['weighted_impressions'];
                } elseif ($p['unweighted_count'] > 0) {
                    $avgPos = $p['unweighted_pos_sum'] / $p['unweighted_count'];
                }

                $ctr = $p['impressions'] > 0 ? $p['clicks'] / $p['impressions'] : 0.0;
                $positionMeta = KeywordRankingFormatter::formatPosition($avgPos);

                $list[] = [
                    'page_url' => $p['page_url'],
                    'page_url_hash' => $p['page_url_hash'],
                    'article_id' => $p['article_id'],
                    'page_title' => $p['page_title'],
                    'clicks' => $p['clicks'],
                    'impressions' => $p['impressions'],
                    'ctr' => $ctr,
                    'avg_position' => $avgPos,
                    'position_meta' => $positionMeta,
                    'last_data_date' => $p['last_data_date'],
                ];
            }

            usort($list, static fn (array $a, array $b): int => ($b['impressions'] <=> $a['impressions']) ?: ($b['clicks'] <=> $a['clicks']));
            $result[$qHash] = $list;
        }

        return $result;
    }

    /**
     * @param  Collection<int, KeywordDailyMetric>  $rows
     * @return array{clicks: int, impressions: int, ctr: float, avg_position: ?float}
     */
    private function aggregateCollection(Collection $rows): array
    {
        $clicks = 0;
        $impressions = 0;
        $weightedPosSum = 0.0;
        $weightedImpressions = 0;
        $unweightedPosSum = 0.0;
        $unweightedCount = 0;

        foreach ($rows as $row) {
            $c = (int) $row->clicks;
            $i = (int) $row->impressions;
            $clicks += $c;
            $impressions += $i;

            if ($row->avg_position !== null) {
                $pos = (float) $row->avg_position;
                if ($i > 0) {
                    $weightedPosSum += $pos * $i;
                    $weightedImpressions += $i;
                }
                $unweightedPosSum += $pos;
                $unweightedCount++;
            }
        }

        $avgPos = null;
        if ($weightedImpressions > 0) {
            $avgPos = $weightedPosSum / $weightedImpressions;
        } elseif ($unweightedCount > 0) {
            $avgPos = $unweightedPosSum / $unweightedCount;
        }

        return [
            'clicks' => $clicks,
            'impressions' => $impressions,
            'ctr' => $impressions > 0 ? $clicks / $impressions : 0.0,
            'avg_position' => $avgPos,
        ];
    }
}
