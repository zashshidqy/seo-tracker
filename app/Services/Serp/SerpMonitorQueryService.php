<?php

namespace App\Services\Serp;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\GscConnection;
use App\Models\KeywordDailyMetric;
use App\Models\KeywordTrackingConfiguration;
use App\Models\ManagedKeyword;
use App\Models\SerpRankSnapshot;
use App\Services\KeywordMonitor\KeywordMonitorQueryService;
use App\Services\KeywordMonitor\KeywordRankingFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SerpMonitorQueryService
{
    public const VALID_TABS = ['overview', 'manage', 'checks', 'history'];

    public const VALID_DEVICE_FILTERS = ['all', 'desktop', 'mobile'];

    public function __construct(
        private readonly KeywordMonitorQueryService $gscQueryService,
    ) {}

    /**
     * Build unified Keyword Monitor data for the 4 free tabs:
     * Overview, Manage Keywords, Manual SERP Checks, and History.
     *
     * @param  array<string, mixed>  $queryParams
     * @return array<string, mixed>
     */
    public function getWorkspaceData(
        ?GscConnection $gscConnection,
        string $tab = 'overview',
        string $search = '',
        string $deviceFilter = 'all',
        string $manageStatus = '',
        ?int $selectedKeywordId = null,
        int $perPage = 20,
        int $currentPage = 1,
        string $path = '/keywords',
        array $queryParams = [],
    ): array {
        $activeTab = in_array($tab, self::VALID_TABS, true) ? $tab : 'overview';
        $normalizedDevice = in_array($deviceFilter, self::VALID_DEVICE_FILTERS, true) ? $deviceFilter : 'all';

        $allManaged = ManagedKeyword::query()
            ->with(['article:id,title,url', 'trackingConfigurations'])
            ->orderByDesc('is_active')
            ->orderBy('keyword')
            ->get();

        $activeKeywords = $allManaged->where('is_active', true)->values();

        $configIds = $allManaged
            ->flatMap(static fn (ManagedKeyword $kw) => $kw->trackingConfigurations->pluck('id'))
            ->values()
            ->all();

        $snapshotsByConfig = $this->latestTwoSnapshotsByConfig($configIds);

        // Lookup GSC Average Position per managed keyword hash (strictly in its own separate column!)
        $gscByHash = $this->loadLatestGscSummaryByHash(
            $gscConnection,
            $allManaged->pluck('keyword_hash')->unique()->values()->all()
        );

        $latestManualCheckAt = SerpRankSnapshot::query()
            ->where('source_type', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION)
            ->max('checked_at');

        $overviewRows = [];
        $checkedCount = 0;
        $uncheckedCount = 0;
        $withGscCount = 0;

        foreach ($activeKeywords as $kw) {
            $desktopCfg = $kw->configurationFor(SerpDevice::Desktop);
            $mobileCfg = $kw->configurationFor(SerpDevice::Mobile);

            $desktopSnaps = $desktopCfg ? ($snapshotsByConfig[$desktopCfg->id] ?? []) : [];
            $mobileSnaps = $mobileCfg ? ($snapshotsByConfig[$mobileCfg->id] ?? []) : [];

            /** @var SerpRankSnapshot|null $desktopLatest */
            $desktopLatest = $desktopSnaps[0] ?? null;
            /** @var SerpRankSnapshot|null $desktopPrev */
            $desktopPrev = $desktopSnaps[1] ?? null;

            /** @var SerpRankSnapshot|null $mobileLatest */
            $mobileLatest = $mobileSnaps[0] ?? null;
            /** @var SerpRankSnapshot|null $mobilePrev */
            $mobilePrev = $mobileSnaps[1] ?? null;

            $hasAnyCheck = $desktopLatest !== null || $mobileLatest !== null;
            if ($hasAnyCheck) {
                $checkedCount++;
            } else {
                $uncheckedCount++;
            }

            $gscMetrics = $gscByHash[$kw->keyword_hash] ?? null;
            if ($gscMetrics !== null) {
                $withGscCount++;
            }

            $desktopRank = SerpRankFormatter::format($desktopLatest?->domain_rank, $desktopLatest?->status);
            $mobileRank = SerpRankFormatter::format($mobileLatest?->domain_rank, $mobileLatest?->status);
            $desktopChange = SerpRankFormatter::compareSnapshots($desktopLatest, $desktopPrev);
            $mobileChange = SerpRankFormatter::compareSnapshots($mobileLatest, $mobilePrev);

            // Best article observed manually (never fabricated from GSC or guesses)
            $bestSnapshot = match (true) {
                $normalizedDevice === 'desktop' => $desktopLatest,
                $normalizedDevice === 'mobile' => $mobileLatest,
                $desktopLatest !== null && $mobileLatest !== null => ($desktopLatest->domain_rank !== null && ($mobileLatest->domain_rank === null || $desktopLatest->domain_rank <= $mobileLatest->domain_rank)) ? $desktopLatest : $mobileLatest,
                default => $desktopLatest ?? $mobileLatest,
            };

            $lastCheckedAt = match (true) {
                $normalizedDevice === 'desktop' => $desktopLatest?->checked_at,
                $normalizedDevice === 'mobile' => $mobileLatest?->checked_at,
                $desktopLatest?->checked_at && $mobileLatest?->checked_at => $desktopLatest->checked_at->gt($mobileLatest->checked_at) ? $desktopLatest->checked_at : $mobileLatest->checked_at,
                default => $desktopLatest?->checked_at ?? $mobileLatest?->checked_at,
            };

            if ($search !== '' && ! str_contains(mb_strtolower($kw->keyword), mb_strtolower($search))) {
                continue;
            }

            $overviewRows[] = [
                'keyword_model' => $kw,
                'google_search_url' => GoogleSearchUrlBuilder::build($kw->keyword, $kw->country_code, $kw->language_code),
                'desktop_ranking' => $desktopRank,
                'desktop_change' => $desktopChange,
                'desktop_checked_at' => $desktopLatest?->checked_at,
                'mobile_ranking' => $mobileRank,
                'mobile_change' => $mobileChange,
                'mobile_checked_at' => $mobileLatest?->checked_at,
                'gsc' => $gscMetrics,
                'best_url' => $bestSnapshot?->best_url,
                'best_title' => $bestSnapshot?->best_title,
                'best_article_id' => $bestSnapshot?->best_article_id,
                'last_checked_at' => $lastCheckedAt,
            ];
        }

        // Paginate overview rows
        $overviewCollection = collect($overviewRows);
        $overviewPaginator = new LengthAwarePaginator(
            items: $overviewCollection->slice(($currentPage - 1) * $perPage, $perPage)->values(),
            total: $overviewCollection->count(),
            perPage: $perPage,
            currentPage: $currentPage,
            options: ['path' => $path, 'query' => $queryParams]
        );
        $overviewPaginator->setPageName('overview_page');

        // Manage Keywords list (all active & inactive with filter + search + pagination)
        $manageQuery = ManagedKeyword::query()
            ->with(['article:id,title,url', 'trackingConfigurations'])
            ->orderByDesc('is_active')
            ->orderBy('keyword');

        if ($search !== '' && $activeTab === 'manage') {
            $manageQuery->where('keyword', 'like', '%'.$search.'%');
        }
        if ($manageStatus === 'active') {
            $manageQuery->where('is_active', true);
        } elseif ($manageStatus === 'inactive') {
            $manageQuery->where('is_active', false);
        }
        $manageKeywords = $manageQuery->paginate($perPage, ['*'], 'manage_page')->withQueryString();

        // Manual History list (strictly filterable by device so Desktop & Mobile histories are never conflated)
        $historyDevice = in_array($normalizedDevice, ['desktop', 'mobile'], true) ? $normalizedDevice : 'desktop';
        $historyQuery = SerpRankSnapshot::query()
            ->with(['managedKeyword:id,keyword,target_url', 'recorder:id,name', 'resultUrls.article:id,title'])
            ->where('source_type', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION)
            ->where('device', $historyDevice)
            ->orderByDesc('checked_at')
            ->orderByDesc('id');

        if ($selectedKeywordId !== null) {
            $historyQuery->where('managed_keyword_id', $selectedKeywordId);
        }
        if ($search !== '' && $activeTab === 'history') {
            $historyQuery->whereHas('managedKeyword', static fn ($q) => $q->where('keyword', 'like', '%'.$search.'%'));
        }

        $historyPaginator = $historyQuery->paginate($perPage, ['*'], 'history_page')->withQueryString();

        // Compute per-row change against previous snapshot of the EXACT same tracking configuration
        $historyItemsWithChange = $this->attachPreviousChangeToHistoryPage($historyPaginator->getCollection());
        $historyPaginator->setCollection($historyItemsWithChange);

        // Recent manual observations for Overview quick feed
        $recentManualChecks = SerpRankSnapshot::query()
            ->with(['managedKeyword:id,keyword', 'recorder:id,name'])
            ->where('source_type', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION)
            ->orderByDesc('checked_at')
            ->limit(5)
            ->get();

        $needsManualReminder = $activeKeywords->isNotEmpty() && (
            $latestManualCheckAt === null
            || now()->subDays(7)->gt($latestManualCheckAt)
        );

        return [
            'active_tab' => $activeTab,
            'device_filter' => $normalizedDevice,
            'history_device' => $historyDevice,
            'summary' => [
                'total_keywords' => $activeKeywords->count(),
                'total_all_managed' => $allManaged->count(),
                'with_gsc_data' => $withGscCount,
                'checked_manual' => $checkedCount,
                'unchecked_manual' => $uncheckedCount,
                'latest_manual_check_at' => $latestManualCheckAt,
                'needs_manual_reminder' => $needsManualReminder,
            ],
            'overview_rows' => $overviewPaginator,
            'manage_keywords' => $manageKeywords,
            'active_keywords_list' => $activeKeywords,
            'snapshots_by_config' => $snapshotsByConfig,
            'history_rows' => $historyPaginator,
            'recent_manual_checks' => $recentManualChecks,
        ];
    }

    /**
     * Build detail view for a single managed keyword:
     * - Separate Desktop manual history & trend chart
     * - Separate Mobile manual history & trend chart
     * - Separate Google Search Console performance panel
     *
     * @return array<string, mixed>
     */
    public function getKeywordDetail(ManagedKeyword $keyword, ?GscConnection $gscConnection = null): array
    {
        $keyword->loadMissing(['article:id,title,url', 'trackingConfigurations']);

        $desktopConfig = $keyword->configurationFor(SerpDevice::Desktop);
        $mobileConfig = $keyword->configurationFor(SerpDevice::Mobile);

        $desktopHistory = $this->historyForConfiguration($desktopConfig);
        $mobileHistory = $this->historyForConfiguration($mobileConfig);

        $desktopLatest = $desktopHistory->first();
        $desktopPrev = $desktopHistory->get(1);
        $mobileLatest = $mobileHistory->first();
        $mobilePrev = $mobileHistory->get(1);

        $gscDetail = null;
        if ($gscConnection !== null && $gscConnection->isConnected() && filled($gscConnection->property_url)) {
            $gscDetail = $this->gscQueryService->getKeywordDetail(
                connection: $gscConnection,
                queryHash: $keyword->keyword_hash,
            );
        }

        return [
            'keyword' => $keyword,
            'google_search_url' => GoogleSearchUrlBuilder::build($keyword->keyword, $keyword->country_code, $keyword->language_code),
            'desktop' => $this->buildDeviceDetailSummary($desktopConfig, $desktopHistory, $desktopLatest, $desktopPrev),
            'mobile' => $this->buildDeviceDetailSummary($mobileConfig, $mobileHistory, $mobileLatest, $mobilePrev),
            'comparison' => SerpRankFormatter::compareDesktopVsMobile($desktopLatest, $mobileLatest),
            'gsc' => $gscDetail,
        ];
    }

    /**
     * @param  list<int>  $configIds
     * @return array<int, array<int, SerpRankSnapshot>>
     */
    private function latestTwoSnapshotsByConfig(array $configIds): array
    {
        if ($configIds === []) {
            return [];
        }

        $all = SerpRankSnapshot::query()
            ->whereIn('tracking_configuration_id', $configIds)
            ->where('source_type', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION)
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->get();

        $grouped = [];
        foreach ($all as $snap) {
            $cid = (int) $snap->tracking_configuration_id;
            if (! isset($grouped[$cid])) {
                $grouped[$cid] = [];
            }
            if (count($grouped[$cid]) < 2) {
                $grouped[$cid][] = $snap;
            }
        }

        return $grouped;
    }

    /**
     * @param  list<string>  $queryHashes
     * @return array<string, array{clicks: int, impressions: int, ctr: float, avg_position: ?float, ranking: array<string, mixed>, period: string}>
     */
    private function loadLatestGscSummaryByHash(?GscConnection $connection, array $queryHashes): array
    {
        if ($connection === null || ! $connection->isConnected() || blank($connection->property_url) || $queryHashes === []) {
            return [];
        }

        $propertyHash = hash('sha256', mb_strtolower(trim((string) $connection->property_url)));
        $latestDate = KeywordDailyMetric::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('search_type', 'web')
            ->max('data_date');

        if ($latestDate === null) {
            return [];
        }

        $endDate = substr((string) $latestDate, 0, 10);
        $startDate = CarbonImmutable::parse($endDate)->subDays(6)->toDateString();

        $rows = KeywordDailyMetric::query()
            ->selectRaw('
                query_hash,
                SUM(clicks) as total_clicks,
                SUM(impressions) as total_impressions,
                CASE WHEN SUM(impressions) > 0 THEN SUM(clicks) / SUM(impressions) ELSE 0 END as ctr,
                CASE WHEN SUM(impressions) > 0 THEN SUM(avg_position * impressions) / SUM(impressions) ELSE NULL END as avg_position
            ')
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('search_type', 'web')
            ->whereIn('query_hash', $queryHashes)
            ->whereDate('data_date', '>=', $startDate)
            ->whereDate('data_date', '<=', $endDate)
            ->groupBy('query_hash')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $pos = $row->avg_position !== null ? (float) $row->avg_position : null;
            $map[(string) $row->query_hash] = [
                'clicks' => (int) $row->total_clicks,
                'impressions' => (int) $row->total_impressions,
                'ctr' => (float) $row->ctr,
                'avg_position' => $pos,
                'ranking' => KeywordRankingFormatter::formatPosition($pos),
                'period' => "{$startDate} s.d. {$endDate}",
            ];
        }

        return $map;
    }

    /**
     * @return Collection<int, SerpRankSnapshot>
     */
    private function historyForConfiguration(?KeywordTrackingConfiguration $config): Collection
    {
        if ($config === null) {
            return collect();
        }

        return SerpRankSnapshot::query()
            ->with(['recorder:id,name', 'resultUrls.article:id,title'])
            ->where('tracking_configuration_id', $config->id)
            ->where('source_type', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION)
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();
    }

    /**
     * @param  Collection<int, SerpRankSnapshot>  $pageItems
     * @return Collection<int, array<string, mixed>>
     */
    private function attachPreviousChangeToHistoryPage(Collection $pageItems): Collection
    {
        return $pageItems->map(function (SerpRankSnapshot $snap): array {
            $previous = SerpRankSnapshot::query()
                ->where('tracking_configuration_id', $snap->tracking_configuration_id)
                ->where('source_type', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION)
                ->where(function ($q) use ($snap): void {
                    $q->where('checked_at', '<', $snap->checked_at)
                        ->orWhere(function ($q2) use ($snap): void {
                            $q2->where('checked_at', '=', $snap->checked_at)
                                ->where('id', '<', $snap->id);
                        });
                })
                ->orderByDesc('checked_at')
                ->orderByDesc('id')
                ->first();

            return [
                'snapshot' => $snap,
                'ranking' => SerpRankFormatter::format($snap->domain_rank, $snap->status, $snap->search_depth),
                'change' => SerpRankFormatter::compareSnapshots($snap, $previous),
            ];
        });
    }

    /**
     * @param  Collection<int, SerpRankSnapshot>  $history
     * @return array<string, mixed>
     */
    private function buildDeviceDetailSummary(
        ?KeywordTrackingConfiguration $config,
        Collection $history,
        ?SerpRankSnapshot $latest,
        ?SerpRankSnapshot $previous,
    ): array {
        $ranking = SerpRankFormatter::format($latest?->domain_rank, $latest?->status);
        $change = SerpRankFormatter::compareSnapshots($latest, $previous);

        $foundRanks = $history
            ->filter(static fn (SerpRankSnapshot $s): bool => $s->status === SerpCheckStatus::Found && $s->domain_rank !== null)
            ->pluck('domain_rank');

        $bestEverRank = $foundRanks->isNotEmpty() ? (int) $foundRanks->min() : null;

        $matchedUrls = [];
        if ($latest !== null) {
            if ($latest->resultUrls->isNotEmpty()) {
                $matchedUrls = $latest->resultUrls->map(static fn ($row): array => [
                    'position' => $row->position,
                    'url' => $row->url,
                    'title' => (string) ($row->title ?? ''),
                    'article_id' => $row->article_id,
                    'article_title' => $row->article?->title,
                    'is_best' => $row->is_best,
                    'is_target' => $row->is_target,
                ])->all();
            } elseif (is_array($latest->matched_urls)) {
                $matchedUrls = $latest->matched_urls;
            }
        }

        $chartPoints = $history
            ->reverse()
            ->values()
            ->map(static fn (SerpRankSnapshot $s): array => [
                'date_label' => $s->checked_at?->timezone(config('app.timezone'))->format('d M H:i') ?? '—',
                'rank' => $s->status === SerpCheckStatus::Found ? $s->domain_rank : null,
                'status' => $s->status->value,
                'status_label' => $s->status->label(),
            ])
            ->all();

        return [
            'config' => $config,
            'latest' => $latest,
            'previous' => $previous,
            'ranking' => $ranking,
            'change' => $change,
            'best_ever_rank' => $bestEverRank,
            'matched_urls' => $matchedUrls,
            'history' => $history,
            'chart_points' => $chartPoints,
        ];
    }
}
