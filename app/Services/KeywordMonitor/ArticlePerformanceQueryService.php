<?php

namespace App\Services\KeywordMonitor;

use App\Enums\SyncStatus;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\KeywordPageMetric;
use App\Models\KeywordSyncHistory;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;

class ArticlePerformanceQueryService
{
    public const VALID_DEVICES = ['desktop', 'mobile', 'all'];

    public const VALID_COUNTRIES = ['ID', 'all'];

    public const VALID_RANGE_FILTERS = ['range_1_10', 'range_11_20', 'range_21_30', 'range_gt_30'];

    public const VALID_SORTS = ['impressions_desc', 'clicks_desc', 'ctr_desc', 'position_asc', 'position_desc', 'keyword_asc'];

    /**
     * Build GSC-only Article Performance dataset strictly from `query + page` rows
     * (`keyword_page_metrics`), separated by device and country.
     * Each `(query, page_url)` combination keeps its own Clicks, Impressions, CTR,
     * and Average Position (GSC) without mixing website-level position or merging URLs.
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
        string $path = '/article-performance',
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
            'total_pairs' => 0,
            'unique_articles' => 0,
            'unique_keywords' => 0,
            'total_clicks' => 0,
            'total_impressions' => 0,
            'avg_ctr' => 0.0,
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
                'device_label' => KeywordMonitorQueryService::deviceLabel($normalizedDevice),
                'country_code' => $normalizedCountry,
                'country_label' => KeywordMonitorQueryService::countryLabel($normalizedCountry),
                'stats' => $emptyStats,
                'rows' => $emptyPaginator,
                'latest_sync' => null,
                'active_sync' => null,
                'recent_syncs' => collect(),
                'latest_data_date' => null,
                'active_start_date' => null,
                'active_end_date' => null,
                'has_data' => false,
            ];
        }

        $propertyUrl = (string) $connection->property_url;
        $propertyHash = GscPerformanceRow::hashProperty($propertyUrl);

        $recentSyncs = KeywordSyncHistory::query()
            ->where('connection_id', $connection->id)
            ->whereIn('sync_scope', [KeywordMonitorSyncService::SCOPE_ARTICLE_PERFORMANCE, KeywordMonitorSyncService::SCOPE_ALL])
            ->latest('id')
            ->limit(10)
            ->get();

        $latestSync = $recentSyncs->first();
        $activeSync = $recentSyncs->first(
            static fn (KeywordSyncHistory $run): bool => in_array($run->status, [SyncStatus::Queued, SyncStatus::Running], true)
        );

        $latestDataDate = KeywordPageMetric::query()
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
                'device_label' => KeywordMonitorQueryService::deviceLabel($normalizedDevice),
                'country_code' => $normalizedCountry,
                'country_label' => KeywordMonitorQueryService::countryLabel($normalizedCountry),
                'stats' => $emptyStats,
                'rows' => $emptyPaginator,
                'latest_sync' => $latestSync,
                'active_sync' => $activeSync,
                'recent_syncs' => $recentSyncs,
                'latest_data_date' => null,
                'active_start_date' => $startDate,
                'active_end_date' => $endDate,
                'has_data' => false,
            ];
        }

        [$activeStart, $activeEnd] = $this->resolveWindow(substr((string) $latestDataDate, 0, 10), $startDate, $endDate);

        $rawRows = KeywordPageMetric::query()
            ->with('article:id,title,url,normalized_url')
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $normalizedDevice)
            ->where('country_code', $normalizedCountry)
            ->whereDate('data_date', '>=', $activeStart)
            ->whereDate('data_date', '<=', $activeEnd)
            ->get();

        $grouped = [];
        $uniqueArticles = [];
        $uniqueKeywords = [];

        foreach ($rawRows as $row) {
            $qHash = (string) $row->query_hash;
            $pHash = (string) $row->page_url_hash;
            $pairKey = "{$qHash}|{$pHash}";

            $uniqueArticles[$pHash] = true;
            $uniqueKeywords[$qHash] = true;

            if (! isset($grouped[$pairKey])) {
                $grouped[$pairKey] = [
                    'query' => (string) $row->query,
                    'query_hash' => $qHash,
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
            $grouped[$pairKey]['clicks'] += $clicks;
            $grouped[$pairKey]['impressions'] += $impressions;

            if ($row->avg_position !== null) {
                $pos = (float) $row->avg_position;
                if ($impressions > 0) {
                    $grouped[$pairKey]['weighted_pos_sum'] += $pos * $impressions;
                    $grouped[$pairKey]['weighted_impressions'] += $impressions;
                }
                $grouped[$pairKey]['unweighted_pos_sum'] += $pos;
                $grouped[$pairKey]['unweighted_count']++;
            }

            if ($grouped[$pairKey]['page_title'] === null && filled($row->article?->title ?: $row->page_title)) {
                $grouped[$pairKey]['page_title'] = $row->article?->title ?: $row->page_title;
            }

            $dateStr = $row->data_date->toDateString();
            if ($dateStr > $grouped[$pairKey]['last_data_date']) {
                $grouped[$pairKey]['last_data_date'] = $dateStr;
            }
        }

        $stats = $emptyStats;
        $stats['unique_articles'] = count($uniqueArticles);
        $stats['unique_keywords'] = count($uniqueKeywords);

        $enriched = [];
        foreach ($grouped as $item) {
            $avgPos = null;
            if ($item['weighted_impressions'] > 0) {
                $avgPos = $item['weighted_pos_sum'] / $item['weighted_impressions'];
            } elseif ($item['unweighted_count'] > 0) {
                $avgPos = $item['unweighted_pos_sum'] / $item['unweighted_count'];
            }

            $ctr = $item['impressions'] > 0 ? $item['clicks'] / $item['impressions'] : 0.0;
            $positionMeta = KeywordRankingFormatter::formatPosition($avgPos);

            $stats['total_pairs']++;
            $stats['total_clicks'] += $item['clicks'];
            $stats['total_impressions'] += $item['impressions'];

            if ($positionMeta['range_bucket'] === 'range_1_10') {
                $stats['range_1_10']++;
            } elseif ($positionMeta['range_bucket'] === 'range_11_20') {
                $stats['range_11_20']++;
            } elseif ($positionMeta['range_bucket'] === 'range_21_30') {
                $stats['range_21_30']++;
            } elseif ($positionMeta['range_bucket'] === 'range_gt_30') {
                $stats['range_gt_30']++;
            }

            $enriched[] = [
                'query' => $item['query'],
                'query_hash' => $item['query_hash'],
                'page_url' => $item['page_url'],
                'page_url_hash' => $item['page_url_hash'],
                'article_id' => $item['article_id'],
                'page_title' => $item['page_title'],
                'clicks' => $item['clicks'],
                'impressions' => $item['impressions'],
                'ctr' => $ctr,
                'avg_position' => $avgPos,
                'position_meta' => $positionMeta,
                'last_data_date' => $item['last_data_date'],
            ];
        }

        $stats['avg_ctr'] = $stats['total_impressions'] > 0
            ? $stats['total_clicks'] / $stats['total_impressions']
            : 0.0;

        // Filter by keyword/URL/title and average position range
        $filtered = array_values(array_filter($enriched, static function (array $item) use ($search, $rangeFilter): bool {
            if ($search !== '') {
                $matchesQuery = mb_stripos($item['query'], $search, 0, 'UTF-8') !== false;
                $matchesUrl = mb_stripos($item['page_url'], $search, 0, 'UTF-8') !== false;
                $matchesTitle = $item['page_title'] !== null && mb_stripos($item['page_title'], $search, 0, 'UTF-8') !== false;

                if (! $matchesQuery && ! $matchesUrl && ! $matchesTitle) {
                    return false;
                }
            }

            if ($rangeFilter !== '' && $item['position_meta']['range_bucket'] !== $rangeFilter) {
                return false;
            }

            return true;
        }));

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
                'keyword_asc' => strcasecmp((string) $a['query'], (string) $b['query'])
                    ?: strcasecmp((string) $a['page_url'], (string) $b['page_url']),
                default => ($b['impressions'] <=> $a['impressions'])
                    ?: ($b['clicks'] <=> $a['clicks']),
            };
        });

        $totalFiltered = count($filtered);
        $safePage = max(1, $currentPage);
        $slice = array_slice($filtered, ($safePage - 1) * $perPage, $perPage);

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
            'device_label' => KeywordMonitorQueryService::deviceLabel($normalizedDevice),
            'country_code' => $normalizedCountry,
            'country_label' => KeywordMonitorQueryService::countryLabel($normalizedCountry),
            'stats' => $stats,
            'rows' => $paginator,
            'latest_sync' => $latestSync,
            'active_sync' => $activeSync,
            'recent_syncs' => $recentSyncs,
            'latest_data_date' => substr((string) $latestDataDate, 0, 10),
            'active_start_date' => $activeStart,
            'active_end_date' => $activeEnd,
            'has_data' => $stats['total_pairs'] > 0,
        ];
    }

    /**
     * Build detail view for a single query showing ALL URLs returned by GSC (`query + page`)
     * with each URL's individual metrics and period history.
     *
     * @return array<string, mixed>|null
     */
    public function getQueryArticlesDetail(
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

        $latestDateForQuery = KeywordPageMetric::query()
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

        $globalLatestDate = KeywordPageMetric::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('search_type', $searchType)
            ->where('device', $normalizedDevice)
            ->where('country_code', $normalizedCountry)
            ->max('data_date') ?? $latestDateForQuery;

        [$activeStart, $activeEnd] = $this->resolveWindow(substr((string) $globalLatestDate, 0, 10), $startDate, $endDate);

        $rows = KeywordPageMetric::query()
            ->with('article:id,title,url,normalized_url')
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

        if ($rows->isEmpty()) {
            $rows = KeywordPageMetric::query()
                ->with('article:id,title,url,normalized_url')
                ->where('connection_id', $connection->id)
                ->where('property_hash', $propertyHash)
                ->where('search_type', $searchType)
                ->where('device', $normalizedDevice)
                ->where('country_code', $normalizedCountry)
                ->where('query_hash', $queryHash)
                ->orderBy('data_date')
                ->get();

            if ($rows->isEmpty()) {
                return null;
            }

            $activeStart = $rows->first()->data_date->toDateString();
            $activeEnd = $rows->last()->data_date->toDateString();
        }

        $queryText = (string) $rows->last()->query;
        $byUrl = [];

        foreach ($rows as $row) {
            $pHash = (string) $row->page_url_hash;
            if (! isset($byUrl[$pHash])) {
                $byUrl[$pHash] = [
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
                    'history' => [],
                ];
            }

            $clicks = (int) $row->clicks;
            $impressions = (int) $row->impressions;
            $pos = $row->avg_position !== null ? (float) $row->avg_position : null;

            $byUrl[$pHash]['clicks'] += $clicks;
            $byUrl[$pHash]['impressions'] += $impressions;

            if ($pos !== null) {
                if ($impressions > 0) {
                    $byUrl[$pHash]['weighted_pos_sum'] += $pos * $impressions;
                    $byUrl[$pHash]['weighted_impressions'] += $impressions;
                }
                $byUrl[$pHash]['unweighted_pos_sum'] += $pos;
                $byUrl[$pHash]['unweighted_count']++;
            }

            if ($byUrl[$pHash]['page_title'] === null && filled($row->article?->title ?: $row->page_title)) {
                $byUrl[$pHash]['page_title'] = $row->article?->title ?: $row->page_title;
            }

            $dateStr = $row->data_date->toDateString();
            if ($dateStr > $byUrl[$pHash]['last_data_date']) {
                $byUrl[$pHash]['last_data_date'] = $dateStr;
            }

            $byUrl[$pHash]['history'][] = [
                'date' => $dateStr,
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => (float) $row->ctr,
                'avg_position' => $pos,
                'position_meta' => KeywordRankingFormatter::formatPosition($pos),
            ];
        }

        $articles = [];
        $totalClicks = 0;
        $totalImpressions = 0;

        foreach ($byUrl as $entry) {
            $avgPos = null;
            if ($entry['weighted_impressions'] > 0) {
                $avgPos = $entry['weighted_pos_sum'] / $entry['weighted_impressions'];
            } elseif ($entry['unweighted_count'] > 0) {
                $avgPos = $entry['unweighted_pos_sum'] / $entry['unweighted_count'];
            }

            $ctr = $entry['impressions'] > 0 ? $entry['clicks'] / $entry['impressions'] : 0.0;
            $totalClicks += $entry['clicks'];
            $totalImpressions += $entry['impressions'];

            $articles[] = [
                'page_url' => $entry['page_url'],
                'page_url_hash' => $entry['page_url_hash'],
                'article_id' => $entry['article_id'],
                'page_title' => $entry['page_title'],
                'clicks' => $entry['clicks'],
                'impressions' => $entry['impressions'],
                'ctr' => $ctr,
                'avg_position' => $avgPos,
                'position_meta' => KeywordRankingFormatter::formatPosition($avgPos),
                'last_data_date' => $entry['last_data_date'],
                'history' => array_reverse($entry['history']),
            ];
        }

        usort($articles, static fn (array $a, array $b): int => ($b['impressions'] <=> $a['impressions']) ?: ($b['clicks'] <=> $a['clicks']));

        return [
            'query' => $queryText,
            'query_hash' => $queryHash,
            'property_url' => $propertyUrl,
            'device' => $normalizedDevice,
            'device_label' => KeywordMonitorQueryService::deviceLabel($normalizedDevice),
            'country_code' => $normalizedCountry,
            'country_label' => KeywordMonitorQueryService::countryLabel($normalizedCountry),
            'active_start_date' => $activeStart,
            'active_end_date' => $activeEnd,
            'last_data_date' => $rows->last()->data_date->toDateString(),
            'total_articles' => count($articles),
            'total_clicks' => $totalClicks,
            'total_impressions' => $totalImpressions,
            'avg_ctr' => $totalImpressions > 0 ? $totalClicks / $totalImpressions : 0.0,
            'articles' => $articles,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveWindow(string $latestDataDate, ?string $startDate, ?string $endDate): array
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

        return [$start->toDateString(), $end->toDateString()];
    }
}
