<?php

namespace App\Services\Seo;

use App\Enums\AuditStatus;
use App\Enums\CheckStatus;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\SyncStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\AuditCheck;
use App\Models\Company;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\KeywordInventoryItem;
use App\Models\SeoIssue;
use App\Models\Website;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\Google\OAuth\GscConnectionStatusService;
use App\Services\Shared\PeriodRange;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Data-driven SEO Overview Dashboard aggregator for `/seo-analysis`.
 *
 * Strictly separates:
 * 1. Google Search Console Organic Performance (real synced rows only — never fabricated)
 * 2. Evidence-based SEO Opportunities (derived from real GSC rows + real open audit issues)
 * 3. Internal Rule-Based Site Health (Native SEO Engine — never mixed with GSC or SERP rank)
 */
class SeoOverviewDashboardService
{
    public const CACHE_TTL_SECONDS = 180;

    public const PER_PAGE = 10;

    public function __construct(
        private readonly GscConnectionService $connectionService,
        private readonly GscConnectionStatusService $connectionStatusService,
        private readonly NativeSeoIntelligenceService $nativeIntelligence,
    ) {}

    /**
     * Build the complete data-driven overview payload strictly scoped to tenant + active website + date range.
     *
     * @param  array{
     *     page_q?: string,
     *     page_sort?: string,
     *     page_dir?: string,
     *     page_page?: int,
     *     query_q?: string,
     *     query_sort?: string,
     *     query_dir?: string,
     *     query_page?: int,
     *     opportunity_type?: string,
     *     compare?: bool
     * }  $options
     * @return array<string, mixed>
     */
    public function build(
        ?Company $company,
        ?Website $website,
        PeriodRange $periodRange,
        array $options = [],
    ): array {
        $gscStatus = $this->connectionStatusService->resolve($website, $company);
        $connection = $gscStatus['connection'] ?? $this->connectionService->activeConnection($company, $website);
        $propertyUrl = $gscStatus['property_url'] ?: $website?->gsc_property_url ?: $connection?->property_url;

        $pageSearch = trim((string) ($options['page_q'] ?? ''));
        $pageSort = $this->normalizeSort((string) ($options['page_sort'] ?? 'clicks'), ['page', 'clicks', 'impressions', 'ctr', 'position']);
        $pageDir = strtolower((string) ($options['page_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $pagePage = max(1, (int) ($options['page_page'] ?? 1));

        $querySearch = trim((string) ($options['query_q'] ?? ''));
        $querySort = $this->normalizeSort((string) ($options['query_sort'] ?? 'clicks'), ['query', 'clicks', 'impressions', 'ctr', 'position']);
        $queryDir = strtolower((string) ($options['query_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $queryPage = max(1, (int) ($options['query_page'] ?? 1));

        $opportunityType = (string) ($options['opportunity_type'] ?? 'all');
        if (! in_array($opportunityType, ['all', 'low_ctr', 'near_page_one', 'declining', 'technical'], true)) {
            $opportunityType = 'all';
        }
        $compareEnabled = (bool) ($options['compare'] ?? true);

        // Collect all connection IDs belonging strictly to the same tenant + active connection
        // so reconnecting Google OAuth for the same property preserves historical daily/comparison data.
        $propertyConnectionIds = $this->resolvePropertyConnectionIds($company, $connection);

        // Cache-key fingerprint includes latest sync run across tenant's property connections & latest audit ID
        $latestSyncId = $propertyConnectionIds !== []
            ? (int) (GscSyncRun::query()->whereIn('connection_id', $propertyConnectionIds)->max('id') ?? 0)
            : 0;
        $latestAuditId = (int) (Audit::query()
            ->when($company !== null, fn ($q) => $q->where('company_id', $company->id))
            ->max('id') ?? 0);

        $cacheKey = sprintf(
            'seo_overview_v3:c%d:w%d:conn%d:sync%d:aud%d:%s:%s:%s',
            $company?->id ?? 0,
            $website?->id ?? 0,
            $connection?->id ?? 0,
            $latestSyncId,
            $latestAuditId,
            $periodRange->startDate,
            $periodRange->endDate,
            $compareEnabled ? 'cmp1' : 'cmp0'
        );

        /** @var array<string, mixed> $baseData */
        $baseData = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use (
            $company,
            $website,
            $connection,
            $propertyConnectionIds,
            $propertyUrl,
            $gscStatus,
            $periodRange,
            $compareEnabled
        ): array {
            $gscPayload = $this->buildGscDataset($connection, $propertyConnectionIds, $propertyUrl, $gscStatus, $periodRange, $compareEnabled);
            $siteHealth = $this->buildSiteHealth($company, $website);
            $trackedUrlMap = $this->buildTrackedArticleMap($company, $website);
            $trackedKeywordMap = $this->buildTrackedKeywordMap($company, $website);
            $opportunities = $this->buildOpportunities(
                company: $company,
                website: $website,
                pages: $gscPayload['all_pages'],
                queries: $gscPayload['all_queries'],
                previousPages: $gscPayload['prev_pages_map'],
                previousQueries: $gscPayload['prev_queries_map'],
                trackedUrlMap: $trackedUrlMap,
                trackedKeywordMap: $trackedKeywordMap,
                siteAvgCtrPct: $gscPayload['kpis']['ctr']['value'],
            );

            return [
                'gsc_state' => $gscPayload['state'],
                'gsc_state_message' => $gscPayload['state_message'],
                'last_synced_at' => $gscPayload['last_synced_at'],
                'has_comparison' => $gscPayload['has_comparison'],
                'kpis' => $gscPayload['kpis'],
                'chart' => $gscPayload['chart'],
                'all_pages' => $gscPayload['all_pages'],
                'all_queries' => $gscPayload['all_queries'],
                'query_pages_map' => $gscPayload['query_pages_map'],
                'tracked_url_map' => $trackedUrlMap,
                'tracked_keyword_map' => $trackedKeywordMap,
                'opportunities' => $opportunities,
                'site_health' => $siteHealth,
            ];
        });

        // Apply interactive search, sorting, and pagination cleanly in memory (fast, preserves full filter state)
        $pagesCollection = collect($baseData['all_pages'])
            ->map(function (array $row) use ($baseData): array {
                $normalized = $this->normalizeUrlForMatch($row['page']);
                $row['article_id'] = $baseData['tracked_url_map'][$normalized]['id'] ?? null;
                $row['article_title'] = $baseData['tracked_url_map'][$normalized]['title'] ?? null;

                return $row;
            });

        if ($pageSearch !== '') {
            $needle = mb_strtolower($pageSearch, 'UTF-8');
            $pagesCollection = $pagesCollection->filter(
                static fn (array $row): bool => str_contains(mb_strtolower($row['page'], 'UTF-8'), $needle)
                    || str_contains(mb_strtolower((string) ($row['article_title'] ?? ''), 'UTF-8'), $needle)
            );
        }

        $pagesSorted = $this->sortRows($pagesCollection, $pageSort, $pageDir);
        $topPages = $this->paginateCollection($pagesSorted, self::PER_PAGE, $pagePage, 'pages_page');

        $queriesCollection = collect($baseData['all_queries'])
            ->map(function (array $row) use ($baseData): array {
                $kwKey = mb_strtolower(trim($row['query']), 'UTF-8');
                $row['keyword_item_id'] = $baseData['tracked_keyword_map'][$kwKey] ?? null;
                $row['mapped_pages'] = $baseData['query_pages_map'][$kwKey] ?? [];

                return $row;
            });

        if ($querySearch !== '') {
            $needle = mb_strtolower($querySearch, 'UTF-8');
            $queriesCollection = $queriesCollection->filter(
                static fn (array $row): bool => str_contains(mb_strtolower($row['query'], 'UTF-8'), $needle)
            );
        }

        $queriesSorted = $this->sortRows($queriesCollection, $querySort, $queryDir);
        $topQueries = $this->paginateCollection($queriesSorted, self::PER_PAGE, $queryPage, 'queries_page');

        $allOpportunities = collect($baseData['opportunities']);
        $opportunityCounts = [
            'all' => $allOpportunities->count(),
            'low_ctr' => $allOpportunities->where('type', 'low_ctr')->count(),
            'near_page_one' => $allOpportunities->where('type', 'near_page_one')->count(),
            'declining' => $allOpportunities->where('type', 'declining')->count(),
            'technical' => $allOpportunities->where('type', 'technical')->count(),
        ];

        $filteredOpportunities = $opportunityType === 'all'
            ? $allOpportunities->values()->all()
            : $allOpportunities->where('type', $opportunityType)->values()->all();

        return [
            'gsc_status' => $gscStatus,
            'gsc_state' => $baseData['gsc_state'],
            'gsc_state_message' => $baseData['gsc_state_message'],
            'last_synced_at' => $baseData['last_synced_at'],
            'has_comparison' => $baseData['has_comparison'],
            'compare_enabled' => $compareEnabled,
            'kpis' => $baseData['kpis'],
            'chart' => $baseData['chart'],
            'top_pages' => $topPages,
            'top_pages_total' => $pagesSorted->count(),
            'top_queries' => $topQueries,
            'top_queries_total' => $queriesSorted->count(),
            'opportunities' => $filteredOpportunities,
            'opportunity_counts' => $opportunityCounts,
            'opportunity_type' => $opportunityType,
            'site_health' => $baseData['site_health'],
            'filters' => [
                'page_q' => $pageSearch,
                'page_sort' => $pageSort,
                'page_dir' => $pageDir,
                'query_q' => $querySearch,
                'query_sort' => $querySort,
                'query_dir' => $queryDir,
            ],
        ];
    }

    /**
     * Resolve connection IDs strictly scoped to the same tenant so reconnecting OAuth
     * for the same GSC property never orphans historical daily/comparison rows.
     *
     * @return list<int>
     */
    private function resolvePropertyConnectionIds(?Company $company, ?GscConnection $connection): array
    {
        if ($connection === null) {
            return [];
        }

        if ($company === null) {
            return [(int) $connection->id];
        }

        $ids = GscConnection::query()
            ->where('company_id', $company->id)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if (! in_array((int) $connection->id, $ids, true)) {
            $ids[] = (int) $connection->id;
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<int>  $propertyConnectionIds
     * @param  array<string, mixed>  $gscStatus
     * @return array<string, mixed>
     */
    private function buildGscDataset(
        ?GscConnection $connection,
        array $propertyConnectionIds,
        ?string $propertyUrl,
        array $gscStatus,
        PeriodRange $periodRange,
        bool $compareEnabled,
    ): array {
        $emptyKpis = $this->formatKpiCards(null, null, null);
        $emptyChart = [
            'has_data' => false,
            'has_comparison' => false,
            'coverage_note' => null,
            'dates' => [],
            'labels' => [],
            'clicks' => [],
            'impressions' => [],
            'ctr' => [],
            'position' => [],
            'prev_clicks' => [],
            'prev_impressions' => [],
            'prev_ctr' => [],
            'prev_position' => [],
        ];

        $emptyResult = fn (string $state, string $message, mixed $lastSyncedAt = null): array => [
            'state' => $state,
            'state_message' => $message,
            'last_synced_at' => $lastSyncedAt,
            'has_comparison' => false,
            'kpis' => $emptyKpis,
            'chart' => $emptyChart,
            'all_pages' => [],
            'all_queries' => [],
            'prev_pages_map' => [],
            'prev_queries_map' => [],
            'query_pages_map' => [],
        ];

        if ($connection === null || blank($propertyUrl)) {
            $fallbackSynced = $gscStatus['last_synced_at'] ?? null;

            return $emptyResult(
                'disconnected',
                'Hubungkan properti Google Search Console untuk melihat performa organik, grafik tren, halaman terbaik, dan query pencarian aktual.',
                $fallbackSynced instanceof DateTimeInterface ? CarbonImmutable::instance($fallbackSynced)->toIso8601String() : null,
            );
        }

        $propertyHash = GscPerformanceRow::hashProperty((string) $propertyUrl);

        $latestRun = GscSyncRun::query()
            ->whereIn('connection_id', $propertyConnectionIds)
            ->where('report_type', GscReportType::Web->value)
            ->latest('id')
            ->first();

        $lastSyncedAt = $gscStatus['last_synced_at']
            ?? $latestRun?->finished_at
            ?? $connection->last_synced_at;
        $lastSyncedAtIso = $lastSyncedAt instanceof DateTimeInterface
            ? CarbonImmutable::instance($lastSyncedAt)->toIso8601String()
            : (is_string($lastSyncedAt) && $lastSyncedAt !== '' ? $lastSyncedAt : null);

        if ($latestRun === null) {
            return $emptyResult(
                'never_synced',
                'Properti Google Search Console sudah terhubung, tetapi belum pernah dilakukan sinkronisasi data.',
                $lastSyncedAtIso,
            );
        }

        // 1. Daily time-series across tenant's property connections (deduplicated strictly by date, latest sync_run_id wins)
        $currentDaily = $this->loadDailySeries(
            connectionIds: $propertyConnectionIds,
            propertyHash: $propertyHash,
            startDate: $periodRange->startDate,
            endDate: $periodRange->endDate,
        );

        $previousDaily = $compareEnabled
            ? $this->loadDailySeries(
                connectionIds: $propertyConnectionIds,
                propertyHash: $propertyHash,
                startDate: $periodRange->previousStartDate,
                endDate: $periodRange->previousEndDate,
            )
            : collect();

        // 2. Page-level rows (latest completed/partial sync run for ['page'] overlapping/matching period)
        [$currentPagesRaw, $currentPagesRun] = $this->loadDimensionalRowsWithRun(
            connectionIds: $propertyConnectionIds,
            propertyHash: $propertyHash,
            preset: GscDimensionPreset::PagePerformance,
            startDate: $periodRange->startDate,
            endDate: $periodRange->endDate,
        );

        [$previousPagesRaw] = $compareEnabled
            ? $this->loadDimensionalRowsWithRun(
                connectionIds: $propertyConnectionIds,
                propertyHash: $propertyHash,
                preset: GscDimensionPreset::PagePerformance,
                startDate: $periodRange->previousStartDate,
                endDate: $periodRange->previousEndDate,
                strictPeriodMatch: true,
                excludeRunId: $currentPagesRun?->id,
                allowEarlierRunFallback: true,
            )
            : [collect(), null];

        // 3. Query-level rows
        [$currentQueriesRaw, $currentQueriesRun] = $this->loadDimensionalRowsWithRun(
            connectionIds: $propertyConnectionIds,
            propertyHash: $propertyHash,
            preset: GscDimensionPreset::QueryPerformance,
            startDate: $periodRange->startDate,
            endDate: $periodRange->endDate,
        );

        [$previousQueriesRaw] = $compareEnabled
            ? $this->loadDimensionalRowsWithRun(
                connectionIds: $propertyConnectionIds,
                propertyHash: $propertyHash,
                preset: GscDimensionPreset::QueryPerformance,
                startDate: $periodRange->previousStartDate,
                endDate: $periodRange->previousEndDate,
                strictPeriodMatch: true,
                excludeRunId: $currentQueriesRun?->id,
                allowEarlierRunFallback: true,
            )
            : [collect(), null];

        // 4. Query + Page mapping (for query drilldown)
        [$queryPageRows] = $this->loadDimensionalRowsWithRun(
            connectionIds: $propertyConnectionIds,
            propertyHash: $propertyHash,
            preset: GscDimensionPreset::QueryPagePerformance,
            startDate: $periodRange->startDate,
            endDate: $periodRange->endDate,
        );

        $queryPagesMap = [];
        foreach ($queryPageRows as $row) {
            $dims = is_array($row->dimensions) ? $row->dimensions : [];
            $queryText = mb_strtolower(trim((string) ($dims['query'] ?? '')), 'UTF-8');
            $pageUrl = trim((string) ($dims['page'] ?? ''));
            if ($queryText === '' || $pageUrl === '') {
                continue;
            }
            $queryPagesMap[$queryText][] = [
                'page' => $pageUrl,
                'clicks' => (int) $row->clicks,
                'impressions' => (int) $row->impressions,
                'ctr_pct' => $row->impressions > 0 ? round(((int) $row->clicks / (int) $row->impressions) * 100, 2) : 0.0,
                'position' => $row->position !== null ? round((float) $row->position, 2) : null,
            ];
        }
        foreach ($queryPagesMap as $qKey => $mapped) {
            usort($mapped, static fn (array $a, array $b): int => ($b['clicks'] <=> $a['clicks']) ?: ($b['impressions'] <=> $a['impressions']));
            $queryPagesMap[$qKey] = array_slice($mapped, 0, 5);
        }

        // Compute authoritative KPI totals honestly:
        // Prefer daily series whenever daily data is up-to-date relative to the page sync (so 7d/1m/custom always recalculate).
        // Only fall back to fuller page-level totals when daily rows are stale (e.g., page run synced newer dates after OAuth reconnect).
        $requestedDays = max(1, (int) CarbonImmutable::parse($periodRange->startDate)->diffInDays(CarbonImmutable::parse($periodRange->endDate)) + 1);
        $latestDailyDate = $currentDaily->isNotEmpty() ? (string) $currentDaily->last()['date'] : null;
        $pageRunEnd = $currentPagesRun?->end_date?->toDateString();
        $dailyIsStaleVsPages = $latestDailyDate !== null
            && $pageRunEnd !== null
            && $requestedDays > 14
            && $latestDailyDate < CarbonImmutable::parse($pageRunEnd)->subDays(3)->toDateString();
        $dailyCoversBetterOrEqual = $currentDaily->isNotEmpty() && ! $dailyIsStaleVsPages;

        $currentSummary = $dailyCoversBetterOrEqual
            ? $this->aggregateDailyCollection($currentDaily)
            : ($currentPagesRaw->isNotEmpty()
                ? $this->aggregatePerformanceRows($currentPagesRaw)
                : ($currentDaily->isNotEmpty()
                    ? $this->aggregateDailyCollection($currentDaily)
                    : ($currentQueriesRaw->isNotEmpty() ? $this->aggregatePerformanceRows($currentQueriesRaw) : null)));

        $previousSummary = null;
        if ($compareEnabled) {
            if ($dailyCoversBetterOrEqual && $previousDaily->isNotEmpty()) {
                $previousSummary = $this->aggregateDailyCollection($previousDaily);
            } elseif (! $dailyCoversBetterOrEqual && $previousPagesRaw->isNotEmpty()) {
                $previousSummary = $this->aggregatePerformanceRows($previousPagesRaw);
            } elseif ($previousDaily->isNotEmpty() && $currentDaily->isNotEmpty()) {
                $previousSummary = $this->aggregateDailyCollection($previousDaily);
            }
        }

        if ($currentSummary === null && $currentPagesRaw->isEmpty() && $currentQueriesRaw->isEmpty()) {
            $state = in_array($latestRun->status, [SyncStatus::Queued, SyncStatus::Running], true)
                ? 'syncing'
                : ($latestRun->status === SyncStatus::Failed ? 'sync_failed' : 'empty');

            $safeRunError = filled($latestRun->error_message)
                ? trim((string) preg_replace(
                    ['/ya29\.[A-Za-z0-9\-_.]+/i', '/1\/\/[A-Za-z0-9\-_.]+/i', '/GOCSPX-[A-Za-z0-9\-_.]+/i', '/Bearer\s+[A-Za-z0-9\-_.]+/i'],
                    '[REDACTED]',
                    (string) $latestRun->error_message
                ))
                : '';

            $msg = match ($state) {
                'syncing' => 'Sinkronisasi Google Search Console sedang berjalan di latar belakang. Data akan tampil otomatis setelah selesai.',
                'sync_failed' => $safeRunError !== ''
                    ? 'Sinkronisasi GSC terakhir gagal: '.$safeRunError
                    : 'Sinkronisasi GSC terakhir gagal. Periksa koneksi Google atau jalankan sinkronisasi ulang.',
                default => "Belum ada data Google Search Console pada rentang {$periodRange->displayRange()}. Ubah rentang tanggal atau jalankan sinkronisasi untuk periode ini.",
            };

            return $emptyResult($state, $msg, $lastSyncedAtIso);
        }

        $prevPagesMap = [];
        foreach ($previousPagesRaw as $row) {
            $pageUrl = trim((string) (($row->dimensions['page'] ?? '')));
            if ($pageUrl !== '') {
                $prevPagesMap[$pageUrl] = [
                    'clicks' => (int) $row->clicks,
                    'impressions' => (int) $row->impressions,
                    'ctr_pct' => $row->impressions > 0 ? round(((int) $row->clicks / (int) $row->impressions) * 100, 2) : 0.0,
                    'position' => $row->position !== null ? round((float) $row->position, 2) : null,
                ];
            }
        }

        $prevQueriesMap = [];
        foreach ($previousQueriesRaw as $row) {
            $qText = trim((string) (($row->dimensions['query'] ?? '')));
            if ($qText !== '') {
                $prevQueriesMap[mb_strtolower($qText, 'UTF-8')] = [
                    'clicks' => (int) $row->clicks,
                    'impressions' => (int) $row->impressions,
                    'ctr_pct' => $row->impressions > 0 ? round(((int) $row->clicks / (int) $row->impressions) * 100, 2) : 0.0,
                    'position' => $row->position !== null ? round((float) $row->position, 2) : null,
                ];
            }
        }

        $allPages = $currentPagesRaw->map(function (GscPerformanceRow $row) use ($prevPagesMap): array {
            $pageUrl = trim((string) ($row->dimensions['page'] ?? ''));
            $clicks = (int) $row->clicks;
            $impressions = (int) $row->impressions;
            $ctrPct = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
            $pos = $row->position !== null ? round((float) $row->position, 2) : null;
            $prev = $prevPagesMap[$pageUrl] ?? null;

            return [
                'page' => $pageUrl,
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => $ctrPct,
                'position' => $pos,
                'clicks_delta_pct' => ($prev !== null && $prev['clicks'] > 0)
                    ? round((($clicks - $prev['clicks']) / $prev['clicks']) * 100, 1)
                    : null,
                'position_delta' => ($prev !== null && $prev['position'] !== null && $pos !== null)
                    ? round($prev['position'] - $pos, 2)
                    : null,
            ];
        })->filter(static fn (array $r): bool => $r['page'] !== '')->values()->all();

        $allQueries = $currentQueriesRaw->map(function (GscPerformanceRow $row) use ($prevQueriesMap): array {
            $qText = trim((string) ($row->dimensions['query'] ?? ''));
            $clicks = (int) $row->clicks;
            $impressions = (int) $row->impressions;
            $ctrPct = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
            $pos = $row->position !== null ? round((float) $row->position, 2) : null;
            $prev = $prevQueriesMap[mb_strtolower($qText, 'UTF-8')] ?? null;

            return [
                'query' => $qText,
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => $ctrPct,
                'position' => $pos,
                'clicks_delta_pct' => ($prev !== null && $prev['clicks'] > 0)
                    ? round((($clicks - $prev['clicks']) / $prev['clicks']) * 100, 1)
                    : null,
                'position_delta' => ($prev !== null && $prev['position'] !== null && $pos !== null)
                    ? round($prev['position'] - $pos, 2)
                    : null,
            ];
        })->filter(static fn (array $r): bool => $r['query'] !== '')->values()->all();

        // Build Chart payload strictly from real daily points
        $prevDailyValues = $previousDaily->values();
        $hasChartComparison = $compareEnabled && $currentDaily->isNotEmpty() && $prevDailyValues->isNotEmpty();
        $latestDailyDate = $currentDaily->isNotEmpty() ? (string) $currentDaily->last()['date'] : null;
        $coverageNote = ($latestDailyDate !== null && $latestDailyDate < CarbonImmutable::parse($periodRange->endDate)->subDays(3)->toDateString())
            ? 'Data tren harian tersedia hingga '.CarbonImmutable::parse($latestDailyDate)->format('d M Y').' · Klik Sinkronkan GSC untuk memperbarui.'
            : null;

        $chart = [
            'has_data' => $currentDaily->isNotEmpty(),
            'has_comparison' => $hasChartComparison,
            'coverage_note' => $coverageNote,
            'dates' => $currentDaily->pluck('date')->values()->all(),
            'labels' => $currentDaily->map(static fn (array $d): string => CarbonImmutable::parse($d['date'])->format('d M'))->values()->all(),
            'clicks' => $currentDaily->pluck('clicks')->values()->all(),
            'impressions' => $currentDaily->pluck('impressions')->values()->all(),
            'ctr' => $currentDaily->pluck('ctr')->values()->all(),
            'position' => $currentDaily->pluck('position')->values()->all(),
            'prev_clicks' => $hasChartComparison ? $currentDaily->values()->map(static fn (array $d, int $i): ?int => isset($prevDailyValues[$i]) ? (int) $prevDailyValues[$i]['clicks'] : null)->all() : [],
            'prev_impressions' => $hasChartComparison ? $currentDaily->values()->map(static fn (array $d, int $i): ?int => isset($prevDailyValues[$i]) ? (int) $prevDailyValues[$i]['impressions'] : null)->all() : [],
            'prev_ctr' => $hasChartComparison ? $currentDaily->values()->map(static fn (array $d, int $i): ?float => isset($prevDailyValues[$i]) ? (float) $prevDailyValues[$i]['ctr'] : null)->all() : [],
            'prev_position' => $hasChartComparison ? $currentDaily->values()->map(static fn (array $d, int $i): ?float => isset($prevDailyValues[$i]) ? $prevDailyValues[$i]['position'] : null)->all() : [],
        ];

        $pagesWithImpressions = count(array_filter($allPages, static fn (array $p): bool => $p['impressions'] > 0));

        return [
            'state' => 'available',
            'state_message' => null,
            'last_synced_at' => $lastSyncedAtIso,
            'has_comparison' => $previousSummary !== null,
            'kpis' => $this->formatKpiCards($currentSummary, $previousSummary, $pagesWithImpressions > 0 ? $pagesWithImpressions : null),
            'chart' => $chart,
            'all_pages' => $allPages,
            'all_queries' => $allQueries,
            'prev_pages_map' => $prevPagesMap,
            'prev_queries_map' => $prevQueriesMap,
            'query_pages_map' => $queryPagesMap,
        ];
    }

    /**
     * Load deduplicated daily GSC rows strictly inside [startDate, endDate].
     * When multiple sync runs contain the same date, always take the row from the latest sync_run_id (never double-sum).
     *
     * @param  list<int>  $connectionIds
     * @return Collection<int, array{date: string, clicks: int, impressions: int, ctr: float, position: ?float}>
     */
    private function loadDailySeries(
        array $connectionIds,
        string $propertyHash,
        string $startDate,
        string $endDate,
    ): Collection {
        if ($connectionIds === []) {
            return collect();
        }

        $rows = GscPerformanceRow::query()
            ->whereIn('connection_id', $connectionIds)
            ->where('property_hash', $propertyHash)
            ->where('report_type', GscReportType::Web->value)
            ->where('end_date', '>=', $startDate)
            ->where('start_date', '<=', $endDate)
            ->orderByDesc('sync_run_id')
            ->orderByDesc('id')
            ->get();

        $byDate = [];
        foreach ($rows as $row) {
            if ($row->dimension_schema !== ['date']) {
                continue;
            }
            $date = trim((string) ($row->dimensions['date'] ?? ''));
            if ($date === '' || $date < $startDate || $date > $endDate) {
                continue;
            }
            // First seen wins because ordered by latest sync_run_id DESC
            if (isset($byDate[$date])) {
                continue;
            }

            $clicks = (int) $row->clicks;
            $impressions = (int) $row->impressions;
            $byDate[$date] = [
                'date' => $date,
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0,
                'position' => $row->position !== null ? round((float) $row->position, 2) : null,
            ];
        }

        ksort($byDate);

        return collect(array_values($byDate));
    }

    /**
     * Load rows for a single non-daily dimension preset from the best matching single sync run (zero double-counting).
     *
     * @param  list<int>  $connectionIds
     * @return array{0: Collection<int, GscPerformanceRow>, 1: ?GscSyncRun}
     */
    private function loadDimensionalRowsWithRun(
        array $connectionIds,
        string $propertyHash,
        GscDimensionPreset $preset,
        string $startDate,
        string $endDate,
        bool $strictPeriodMatch = false,
        ?int $excludeRunId = null,
        bool $allowEarlierRunFallback = false,
    ): array {
        if ($connectionIds === []) {
            return [collect(), null];
        }

        $targetSchema = $preset->dimensions();

        $runs = GscSyncRun::query()
            ->whereIn('connection_id', $connectionIds)
            ->where('report_type', GscReportType::Web->value)
            ->whereIn('status', [SyncStatus::Completed->value, SyncStatus::Partial->value])
            ->when($excludeRunId !== null, fn ($q) => $q->where('id', '!=', $excludeRunId))
            ->latest('id')
            ->limit(60)
            ->get()
            ->filter(static fn (GscSyncRun $run): bool => $run->dimension_schema === $targetSchema)
            ->values();

        if ($runs->isEmpty()) {
            return [collect(), null];
        }

        // Priority 1: Exact date range match
        $selectedRun = $runs->first(
            static fn (GscSyncRun $run): bool => $run->start_date?->toDateString() === $startDate
                && $run->end_date?->toDateString() === $endDate
        );

        // Priority 2: Overlapping date range (only when not strict comparison)
        if ($selectedRun === null && ! $strictPeriodMatch) {
            $selectedRun = $runs->first(
                static fn (GscSyncRun $run): bool => $run->start_date !== null
                    && $run->end_date !== null
                    && $run->start_date->toDateString() <= $endDate
                    && $run->end_date->toDateString() >= $startDate
            );
        }

        // Priority 3 (Comparison fallback): Earlier distinct run covering the previous window
        if ($selectedRun === null && $allowEarlierRunFallback) {
            $selectedRun = $runs->first(
                static fn (GscSyncRun $run): bool => $run->start_date !== null
                    && $run->end_date !== null
                    && $run->start_date->toDateString() <= $endDate
                    && $run->end_date->toDateString() >= $startDate
                    && $run->start_date->toDateString() <= CarbonImmutable::parse($endDate)->subDays(7)->toDateString()
            );
        }

        if ($selectedRun === null) {
            return [collect(), null];
        }

        $rows = GscPerformanceRow::query()
            ->where('connection_id', $selectedRun->connection_id)
            ->where('property_hash', $propertyHash)
            ->where('report_type', GscReportType::Web->value)
            ->where('sync_run_id', $selectedRun->id)
            ->get();

        return [$rows, $selectedRun];
    }

    /**
     * @param  Collection<int, array{date: string, clicks: int, impressions: int, ctr: float, position: ?float}>  $daily
     * @return array{clicks: int, impressions: int, ctr_pct: ?float, avg_position: ?float}
     */
    private function aggregateDailyCollection(Collection $daily): array
    {
        $clicks = (int) $daily->sum('clicks');
        $impressions = (int) $daily->sum('impressions');
        $ctrPct = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : null;

        $posNum = 0.0;
        $posDen = 0;
        foreach ($daily as $row) {
            if ($row['position'] !== null && $row['impressions'] > 0) {
                $posNum += (float) $row['position'] * (int) $row['impressions'];
                $posDen += (int) $row['impressions'];
            }
        }

        return [
            'clicks' => $clicks,
            'impressions' => $impressions,
            'ctr_pct' => $ctrPct,
            'avg_position' => $posDen > 0 ? round($posNum / $posDen, 2) : null,
        ];
    }

    /**
     * @param  Collection<int, GscPerformanceRow>  $rows
     * @return array{clicks: int, impressions: int, ctr_pct: ?float, avg_position: ?float}
     */
    private function aggregatePerformanceRows(Collection $rows): array
    {
        $clicks = (int) $rows->sum('clicks');
        $impressions = (int) $rows->sum('impressions');
        $ctrPct = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : null;

        $posNum = 0.0;
        $posDen = 0;
        foreach ($rows as $row) {
            if ($row->position !== null && $row->impressions > 0) {
                $posNum += (float) $row->position * (int) $row->impressions;
                $posDen += (int) $row->impressions;
            }
        }

        return [
            'clicks' => $clicks,
            'impressions' => $impressions,
            'ctr_pct' => $ctrPct,
            'avg_position' => $posDen > 0 ? round($posNum / $posDen, 2) : null,
        ];
    }

    /**
     * @param  ?array{clicks: int, impressions: int, ctr_pct: ?float, avg_position: ?float}  $current
     * @param  ?array{clicks: int, impressions: int, ctr_pct: ?float, avg_position: ?float}  $previous
     * @return array<string, array<string, mixed>>
     */
    private function formatKpiCards(?array $current, ?array $previous, ?int $activePagesCount): array
    {
        $clicksDelta = ($current !== null && $previous !== null && $previous['clicks'] > 0)
            ? round((($current['clicks'] - $previous['clicks']) / $previous['clicks']) * 100, 1)
            : null;

        $imprDelta = ($current !== null && $previous !== null && $previous['impressions'] > 0)
            ? round((($current['impressions'] - $previous['impressions']) / $previous['impressions']) * 100, 1)
            : null;

        $ctrDeltaPp = ($current !== null && $previous !== null && $current['ctr_pct'] !== null && $previous['ctr_pct'] !== null)
            ? round($current['ctr_pct'] - $previous['ctr_pct'], 2)
            : null;

        // Positive position delta means position improved (lower number is better!)
        $posDelta = ($current !== null && $previous !== null && $current['avg_position'] !== null && $previous['avg_position'] !== null)
            ? round($previous['avg_position'] - $current['avg_position'], 2)
            : null;

        return [
            'clicks' => [
                'label' => 'Organic Clicks',
                'value' => $current['clicks'] ?? null,
                'formatted' => $current !== null ? number_format($current['clicks'], 0, ',', '.') : '—',
                'delta' => $clicksDelta,
                'delta_label' => $clicksDelta !== null
                    ? ($clicksDelta >= 0 ? '+' : '').number_format($clicksDelta, 1, ',', '.').'% dibanding periode sebelumnya'
                    : null,
                'trend' => $clicksDelta === null ? 'neutral' : ($clicksDelta > 0 ? 'up' : ($clicksDelta < 0 ? 'down' : 'flat')),
                'tooltip' => 'Total klik organik dari hasil pencarian Google berdasarkan data Google Search Console pada periode aktif.',
            ],
            'impressions' => [
                'label' => 'Total Impressions',
                'value' => $current['impressions'] ?? null,
                'formatted' => $current !== null ? number_format($current['impressions'], 0, ',', '.') : '—',
                'delta' => $imprDelta,
                'delta_label' => $imprDelta !== null
                    ? ($imprDelta >= 0 ? '+' : '').number_format($imprDelta, 1, ',', '.').'% dibanding periode sebelumnya'
                    : null,
                'trend' => $imprDelta === null ? 'neutral' : ($imprDelta > 0 ? 'up' : ($imprDelta < 0 ? 'down' : 'flat')),
                'tooltip' => 'Jumlah kemunculan halaman website pada hasil pencarian Google selama periode aktif.',
            ],
            'ctr' => [
                'label' => 'Average CTR',
                'value' => $current['ctr_pct'] ?? null,
                'formatted' => ($current !== null && $current['ctr_pct'] !== null)
                    ? number_format($current['ctr_pct'], 2, ',', '.').'%'
                    : '—',
                'delta' => $ctrDeltaPp,
                'delta_label' => $ctrDeltaPp !== null
                    ? ($ctrDeltaPp >= 0 ? '+' : '').number_format($ctrDeltaPp, 2, ',', '.').' poin persentase'
                    : null,
                'trend' => $ctrDeltaPp === null ? 'neutral' : ($ctrDeltaPp > 0 ? 'up' : ($ctrDeltaPp < 0 ? 'down' : 'flat')),
                'tooltip' => 'Rasio klik terhadap impresi (Total Clicks / Total Impressions × 100%).',
            ],
            'position' => [
                'label' => 'Average Position',
                'value' => $current['avg_position'] ?? null,
                'formatted' => ($current !== null && $current['avg_position'] !== null)
                    ? number_format($current['avg_position'], 1, ',', '.')
                    : '—',
                'delta' => $posDelta,
                'delta_label' => $posDelta !== null
                    ? ($posDelta > 0
                        ? 'Membaik '.number_format($posDelta, 1, ',', '.').' posisi'
                        : ($posDelta < 0
                            ? 'Turun '.number_format(abs($posDelta), 1, ',', '.').' posisi'
                            : 'Stabil dibanding periode sebelumnya'))
                    : null,
                'trend' => $posDelta === null ? 'neutral' : ($posDelta > 0 ? 'up' : ($posDelta < 0 ? 'down' : 'flat')),
                'tooltip' => 'Rata-rata posisi berbobot impresi dari Google Search Console (nilai lebih kecil lebih baik). Ini BUKAN exact SERP rank aktual.',
            ],
            'active_pages' => [
                'label' => 'Halaman Tampil di GSC',
                'value' => $activePagesCount,
                'formatted' => $activePagesCount !== null ? number_format($activePagesCount, 0, ',', '.') : '—',
                'tooltip' => 'Jumlah URL unik yang memperoleh minimal 1 impresi di Google Search Console pada periode aktif.',
            ],
        ];
    }

    /**
     * Build strictly evidence-based SEO Opportunities from actual GSC rows + real open technical audit issues.
     * Never fabricates recommendations or promises guaranteed ranking gains.
     *
     * @param  list<array<string, mixed>>  $pages
     * @param  list<array<string, mixed>>  $queries
     * @param  array<string, array<string, mixed>>  $previousPages
     * @param  array<string, array<string, mixed>>  $previousQueries
     * @param  array<string, array{id: int, title: string}>  $trackedUrlMap
     * @param  array<string, int>  $trackedKeywordMap
     * @return list<array<string, mixed>>
     */
    private function buildOpportunities(
        ?Company $company,
        ?Website $website,
        array $pages,
        array $queries,
        array $previousPages,
        array $previousQueries,
        array $trackedUrlMap,
        array $trackedKeywordMap,
        ?float $siteAvgCtrPct,
    ): array {
        $items = [];
        $ctrThreshold = $siteAvgCtrPct !== null ? min(2.5, max(1.0, round($siteAvgCtrPct * 0.7, 2))) : 2.0;

        // 1. High Impressions, Low CTR (Pages first, then Queries)
        $lowCtrPages = collect($pages)
            ->filter(static fn (array $p): bool => $p['impressions'] >= 50 && $p['ctr'] < $ctrThreshold)
            ->sortByDesc('impressions')
            ->take(3);

        foreach ($lowCtrPages as $page) {
            $normalized = $this->normalizeUrlForMatch($page['page']);
            $articleId = $trackedUrlMap[$normalized]['id'] ?? null;

            $items[] = [
                'type' => 'low_ctr',
                'type_label' => 'High Impressions, Low CTR',
                'priority' => $page['impressions'] >= 300 ? 'high' : 'medium',
                'target' => $page['page'],
                'target_kind' => 'page',
                'evidence' => number_format($page['impressions'], 0, ',', '.').' impressions · '.number_format($page['clicks'], 0, ',', '.').' clicks · CTR '.number_format($page['ctr'], 2, ',', '.').'%',
                'action' => 'Evaluasi relevansi title tag dan meta description agar lebih menarik diklik di hasil pencarian.',
                'link' => $articleId !== null
                    ? route('articles.show', $articleId)
                    : route('performance.index', ['preset' => 'page_performance', 'q' => $page['page']]),
                'link_label' => $articleId !== null ? 'Buka Detail Halaman' : 'Lihat di GSC',
            ];
        }

        // 2. Near Page One (Queries with Avg. Position 4.0 - 20.0)
        $nearPageOne = collect($queries)
            ->filter(static fn (array $q): bool => $q['position'] !== null && $q['position'] >= 4.0 && $q['position'] <= 20.0 && $q['impressions'] >= 20)
            ->sortByDesc('impressions')
            ->take(3);

        foreach ($nearPageOne as $query) {
            $kwId = $trackedKeywordMap[mb_strtolower(trim($query['query']), 'UTF-8')] ?? null;

            $items[] = [
                'type' => 'near_page_one',
                'type_label' => 'Near Page One',
                'priority' => $query['position'] <= 12.0 ? 'high' : 'medium',
                'target' => $query['query'],
                'target_kind' => 'query',
                'evidence' => 'Avg. Position '.number_format((float) $query['position'], 1, ',', '.').' · '.number_format($query['impressions'], 0, ',', '.').' impressions · '.number_format($query['clicks'], 0, ',', '.').' clicks',
                'action' => 'Perkuat kedalaman konten, struktur subheading, dan internal link menuju halaman yang relevan untuk query ini.',
                'link' => $kwId !== null
                    ? route('keyword-inventory.show', $kwId)
                    : route('performance.index', ['preset' => 'query_performance', 'q' => $query['query']]),
                'link_label' => $kwId !== null ? 'Analisis Keyword' : 'Lihat di GSC',
            ];
        }

        // 3. Declining Performance (only when real previous comparison rows exist)
        $decliningPages = collect($pages)
            ->filter(function (array $p) use ($previousPages): bool {
                $prev = $previousPages[$p['page']] ?? null;
                if ($prev === null) {
                    return false;
                }
                $clicksDrop = $prev['clicks'] >= 5 && $p['clicks'] < ($prev['clicks'] * 0.8);
                $imprDrop = $prev['impressions'] >= 50 && $p['impressions'] < ($prev['impressions'] * 0.75);

                return $clicksDrop || $imprDrop;
            })
            ->sortBy(static fn (array $p): int => $p['clicks'] - ($previousPages[$p['page']]['clicks'] ?? $p['clicks']))
            ->take(3);

        foreach ($decliningPages as $page) {
            $prev = $previousPages[$page['page']];
            $normalized = $this->normalizeUrlForMatch($page['page']);
            $articleId = $trackedUrlMap[$normalized]['id'] ?? null;

            $items[] = [
                'type' => 'declining',
                'type_label' => 'Declining Performance',
                'priority' => 'high',
                'target' => $page['page'],
                'target_kind' => 'page',
                'evidence' => 'Clicks '.number_format($prev['clicks'], 0, ',', '.').' → '.number_format($page['clicks'], 0, ',', '.').' · Impressions '.number_format($prev['impressions'], 0, ',', '.').' → '.number_format($page['impressions'], 0, ',', '.'),
                'action' => 'Periksa kesegaran konten, perubahan intent pencarian, serta status teknis halaman dibanding periode sebelumnya.',
                'link' => $articleId !== null
                    ? route('articles.show', $articleId)
                    : route('performance.index', ['preset' => 'page_performance', 'q' => $page['page']]),
                'link_label' => $articleId !== null ? 'Periksa Halaman' : 'Lihat Tren',
            ];
        }

        // 4. Technical & On-Page Issues from real latest audit
        $openIssues = SeoIssue::query()
            ->when($company !== null, fn ($q) => $q->where('company_id', $company->id))
            ->where('status', IssueStatus::Open->value)
            ->whereIn('severity', [IssueSeverity::Critical->value, IssueSeverity::High->value])
            ->with(['audit.article:id,title,normalized_url,website_id'])
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 ELSE 3 END")
            ->latest('id')
            ->limit(15)
            ->get()
            ->filter(function (SeoIssue $issue) use ($website): bool {
                if ($website === null) {
                    return true;
                }
                $artWebsiteId = $issue->audit?->article?->website_id;

                return $artWebsiteId === null || (int) $artWebsiteId === (int) $website->id;
            })
            ->take(4);

        foreach ($openIssues as $issue) {
            $article = $issue->audit?->article;
            $items[] = [
                'type' => 'technical',
                'type_label' => 'Technical Issue',
                'priority' => $issue->severity === IssueSeverity::Critical ? 'critical' : 'high',
                'target' => $article?->normalized_url ?: ($article?->title ?: $issue->title),
                'target_kind' => 'issue',
                'evidence' => strtoupper((string) $issue->severity?->value).' · '.($issue->title ?: $issue->issue_key),
                'action' => $issue->recommendation ?: ($issue->description ?: 'Tinjau detail audit dan selesaikan temuan teknis ini.'),
                'link' => route('seo-issues.show', $issue),
                'link_label' => 'Tinjau Issue',
            ];
        }

        return $items;
    }

    /**
     * Build compact, deterministic Site Health summary from Native SEO Engine (strictly separated from GSC).
     *
     * @return array<string, mixed>
     */
    private function buildSiteHealth(?Company $company, ?Website $website): array
    {
        $nativeOverview = $this->nativeIntelligence->websiteOverview($company, $website);

        $latestAuditIds = Article::query()
            ->when($company !== null, fn ($q) => $q->where('company_id', $company->id))
            ->when($website !== null, function ($q) use ($website): void {
                $q->where(function ($sub) use ($website): void {
                    $sub->where('website_id', $website->id)->orWhereNull('website_id');
                });
            })
            ->where('is_active', true)
            ->with(['latestAudit:id,article_id,status,seo_score,completed_at'])
            ->get()
            ->map(static fn (Article $a): ?Audit => $a->latestAudit)
            ->filter(static fn (?Audit $a): bool => $a !== null && in_array($a->status, [AuditStatus::Completed, AuditStatus::Partial], true))
            ->values();

        $auditIds = $latestAuditIds->pluck('id')->all();
        $scores = $latestAuditIds->pluck('seo_score')->filter(static fn (mixed $v): bool => $v !== null);
        $overallScore = $scores->isNotEmpty() ? round((float) $scores->avg(), 1) : null;
        $lastAuditedAtRaw = $latestAuditIds->max('completed_at');
        $lastAuditedAtIso = $lastAuditedAtRaw instanceof DateTimeInterface
            ? CarbonImmutable::instance($lastAuditedAtRaw)->toIso8601String()
            : (is_string($lastAuditedAtRaw) && $lastAuditedAtRaw !== '' ? $lastAuditedAtRaw : null);

        $passedChecks = $auditIds !== []
            ? AuditCheck::query()->whereIn('audit_id', $auditIds)->where('status', CheckStatus::Pass->value)->count()
            : 0;
        $warningChecks = $auditIds !== []
            ? AuditCheck::query()->whereIn('audit_id', $auditIds)->where('status', CheckStatus::Warning->value)->count()
            : 0;

        $openIssueCounts = SeoIssue::query()
            ->when($company !== null, fn ($q) => $q->where('company_id', $company->id))
            ->where('status', IssueStatus::Open->value)
            ->selectRaw('severity, COUNT(*) as cnt')
            ->groupBy('severity')
            ->pluck('cnt', 'severity');

        $criticalCount = (int) ($openIssueCounts[IssueSeverity::Critical->value] ?? 0);
        $highCount = (int) ($openIssueCounts[IssueSeverity::High->value] ?? 0);
        $mediumLowCount = (int) ($openIssueCounts[IssueSeverity::Medium->value] ?? 0)
            + (int) ($openIssueCounts[IssueSeverity::Low->value] ?? 0);

        $auditPillars = array_values(array_filter(
            $nativeOverview['pillars'],
            static fn (array $p): bool => $p['key'] !== 'search_performance'
        ));

        return [
            'overall_score' => $overallScore,
            'status_label' => $overallScore === null
                ? 'Belum Diaudit'
                : ($overallScore >= 80.0 ? 'Sehat' : ($overallScore >= 60.0 ? 'Perlu Optimasi' : 'Perlu Perhatian')),
            'status_variant' => $overallScore === null
                ? 'neutral'
                : ($overallScore >= 80.0 ? 'pass' : ($overallScore >= 60.0 ? 'warning' : 'fail')),
            'critical_issues' => $criticalCount,
            'warning_issues' => $highCount + $mediumLowCount,
            'warning_checks' => $warningChecks,
            'passed_checks' => $passedChecks,
            'audited_pages' => $nativeOverview['audited_pages'],
            'total_pages' => $nativeOverview['total_pages'],
            'last_audited_at' => $lastAuditedAtIso,
            'engine_version' => $nativeOverview['engine_version'],
            'disclaimer' => $nativeOverview['disclaimer'],
            'pillars' => $auditPillars,
            'open_total' => $nativeOverview['architecture_facts']['open_total'],
        ];
    }

    /**
     * @return array<string, array{id: int, title: string}>
     */
    private function buildTrackedArticleMap(?Company $company, ?Website $website): array
    {
        $articles = Article::query()
            ->when($company !== null, fn ($q) => $q->where('company_id', $company->id))
            ->when($website !== null, function ($q) use ($website): void {
                $q->where(function ($sub) use ($website): void {
                    $sub->where('website_id', $website->id)->orWhereNull('website_id');
                });
            })
            ->where('is_active', true)
            ->get(['id', 'title', 'normalized_url']);

        $map = [];
        foreach ($articles as $article) {
            $key = $this->normalizeUrlForMatch((string) $article->normalized_url);
            if ($key !== '') {
                $map[$key] = [
                    'id' => (int) $article->id,
                    'title' => (string) ($article->title ?: ''),
                ];
            }
        }

        return $map;
    }

    /**
     * @return array<string, int>
     */
    private function buildTrackedKeywordMap(?Company $company, ?Website $website): array
    {
        $items = KeywordInventoryItem::query()
            ->when($company !== null, fn ($q) => $q->where('company_id', $company->id))
            ->when($website !== null, fn ($q) => $q->where('website_id', $website->id))
            ->get(['id', 'keyword']);

        $map = [];
        foreach ($items as $item) {
            $key = mb_strtolower(trim((string) $item->keyword), 'UTF-8');
            if ($key !== '') {
                $map[$key] = (int) $item->id;
            }
        }

        return $map;
    }

    private function normalizeUrlForMatch(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return '';
        }

        $parsed = parse_url($trimmed);
        $host = strtolower((string) ($parsed['host'] ?? ''));
        $host = preg_replace('/^www\./', '', $host) ?: $host;
        $path = rtrim((string) ($parsed['path'] ?? ''), '/');

        return $host.($path === '' ? '/' : $path);
    }

    /**
     * @param  list<string>  $allowed
     */
    private function normalizeSort(string $candidate, array $allowed): string
    {
        return in_array($candidate, $allowed, true) ? $candidate : 'clicks';
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function sortRows(Collection $rows, string $sortBy, string $dir): Collection
    {
        $asc = $dir === 'asc';

        return $rows->sort(static function (array $a, array $b) use ($sortBy, $asc): int {
            $va = $a[$sortBy] ?? null;
            $vb = $b[$sortBy] ?? null;

            if ($va === null && $vb === null) {
                return 0;
            }
            if ($va === null) {
                return 1;
            }
            if ($vb === null) {
                return -1;
            }

            $cmp = is_string($va)
                ? strcasecmp($va, (string) $vb)
                : ($va <=> $vb);

            if ($cmp === 0 && $sortBy === 'clicks') {
                return ($b['impressions'] ?? 0) <=> ($a['impressions'] ?? 0);
            }

            return $asc ? $cmp : -$cmp;
        })->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function paginateCollection(Collection $rows, int $perPage, int $currentPage, string $pageName): LengthAwarePaginator
    {
        $total = $rows->count();
        $sliced = $rows->forPage($currentPage, $perPage)->values();

        return new LengthAwarePaginator(
            items: $sliced,
            total: $total,
            perPage: $perPage,
            currentPage: $currentPage,
            options: [
                'path' => request()->url(),
                'pageName' => $pageName,
                'query' => request()->query(),
            ]
        );
    }
}
