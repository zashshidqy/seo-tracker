<?php

namespace App\Services\Serp;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\GscConnection;
use App\Models\KeywordTrackingConfiguration;
use App\Models\ManagedKeyword;
use App\Models\SerpRankSnapshot;
use App\Models\SerpSyncHistory;
use App\Services\KeywordMonitor\KeywordMonitorQueryService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SerpMonitorQueryService
{
    public const VALID_TABS = ['desktop', 'mobile', 'compare'];

    public const VALID_PAGE_FILTERS = ['page_1', 'page_2', 'page_3', '30_plus'];

    public const VALID_STATUS_FILTERS = ['found', 'not_found_within_limit', 'failed', 'unchecked'];

    public function __construct(
        private readonly SerpProviderManager $providerManager,
        private readonly ManagedKeywordService $managedKeywordService,
        private readonly KeywordMonitorQueryService $gscQueryService,
    ) {}

    /**
     * Build complete SERP Keyword Monitor view model (strictly separated from GSC).
     *
     * @param  array<string, mixed>  $queryParams
     * @return array<string, mixed>
     */
    public function getOverview(
        string $tab = 'desktop',
        string $search = '',
        string $pageFilter = '',
        string $statusFilter = '',
        int $perPage = 20,
        int $currentPage = 1,
        string $path = '/keywords',
        array $queryParams = [],
    ): array {
        $activeTab = in_array($tab, self::VALID_TABS, true) ? $tab : 'desktop';
        $provider = $this->providerManager->summary();
        $usage = $this->managedKeywordService->estimateUsage();

        $activeSync = SerpSyncHistory::query()
            ->whereIn('status', [SerpSyncHistory::STATUS_QUEUED, SerpSyncHistory::STATUS_RUNNING])
            ->latest('id')
            ->first();

        $recentSyncs = SerpSyncHistory::query()
            ->with(['triggeredBy:id,name', 'managedKeyword:id,keyword'])
            ->latest('id')
            ->limit(8)
            ->get();

        $keywords = ManagedKeyword::query()
            ->with(['article:id,title,url', 'trackingConfigurations'])
            ->where('is_active', true)
            ->orderBy('keyword')
            ->get();

        $configIds = $keywords
            ->flatMap(static fn (ManagedKeyword $kw) => $kw->trackingConfigurations->pluck('id'))
            ->values()
            ->all();

        // Fetch up to 2 most recent snapshots per tracking configuration cleanly in one query.
        $snapshotsByConfig = $this->latestTwoSnapshotsByConfig($configIds);

        $desktopLastChecked = null;
        $mobileLastChecked = null;
        $foundDesktop = 0;
        $foundMobile = 0;

        $summaryForActiveDevice = [
            'total_active' => $keywords->count(),
            'found_desktop' => 0,
            'found_mobile' => 0,
            'not_found' => 0,
            'failed' => 0,
            'page_1' => 0,
            'page_2' => 0,
            'page_3' => 0,
            'page_30_plus' => 0,
        ];

        $deviceRows = [];
        $compareRows = [];
        $targetDevice = $activeTab === 'mobile' ? SerpDevice::Mobile : SerpDevice::Desktop;

        foreach ($keywords as $keyword) {
            $desktopConfig = $keyword->configurationFor(SerpDevice::Desktop);
            $mobileConfig = $keyword->configurationFor(SerpDevice::Mobile);

            $desktopSnaps = $desktopConfig ? ($snapshotsByConfig[$desktopConfig->id] ?? []) : [];
            $mobileSnaps = $mobileConfig ? ($snapshotsByConfig[$mobileConfig->id] ?? []) : [];

            /** @var SerpRankSnapshot|null $desktopLatest */
            $desktopLatest = $desktopSnaps[0] ?? null;
            /** @var SerpRankSnapshot|null $desktopPrev */
            $desktopPrev = $desktopSnaps[1] ?? null;

            /** @var SerpRankSnapshot|null $mobileLatest */
            $mobileLatest = $mobileSnaps[0] ?? null;
            /** @var SerpRankSnapshot|null $mobilePrev */
            $mobilePrev = $mobileSnaps[1] ?? null;

            if ($desktopLatest?->checked_at !== null && ($desktopLastChecked === null || $desktopLatest->checked_at->gt($desktopLastChecked))) {
                $desktopLastChecked = $desktopLatest->checked_at;
            }
            if ($mobileLatest?->checked_at !== null && ($mobileLastChecked === null || $mobileLatest->checked_at->gt($mobileLastChecked))) {
                $mobileLastChecked = $mobileLatest->checked_at;
            }

            if ($desktopLatest?->status === SerpCheckStatus::Found && $desktopLatest->domain_rank !== null) {
                $foundDesktop++;
            }
            if ($mobileLatest?->status === SerpCheckStatus::Found && $mobileLatest->domain_rank !== null) {
                $foundMobile++;
            }

            $activeConfig = $targetDevice === SerpDevice::Mobile ? $mobileConfig : $desktopConfig;
            $activeLatest = $targetDevice === SerpDevice::Mobile ? $mobileLatest : $desktopLatest;
            $activePrev = $targetDevice === SerpDevice::Mobile ? $mobilePrev : $desktopPrev;

            $effectiveStatus = $activeLatest?->status ?? ($provider['is_configured'] ? null : SerpCheckStatus::ProviderUnconfigured);
            $ranking = SerpRankFormatter::format(
                rank: $activeLatest?->domain_rank,
                status: $effectiveStatus,
                depth: $activeConfig?->search_depth ?? ManagedKeywordService::DEFAULT_SEARCH_DEPTH,
            );
            $change = SerpRankFormatter::compareSnapshots($activeLatest, $activePrev);

            // Tally stats for active device tab (or Desktop when on compare tab)
            if ($ranking['status_code'] === SerpCheckStatus::NotFoundWithinLimit->value) {
                $summaryForActiveDevice['not_found']++;
            } elseif ($ranking['status_code'] === SerpCheckStatus::Failed->value) {
                $summaryForActiveDevice['failed']++;
            } elseif ($ranking['page_bucket'] === 'page_1') {
                $summaryForActiveDevice['page_1']++;
            } elseif ($ranking['page_bucket'] === 'page_2') {
                $summaryForActiveDevice['page_2']++;
            } elseif ($ranking['page_bucket'] === 'page_3') {
                $summaryForActiveDevice['page_3']++;
            } elseif ($ranking['page_bucket'] === '30_plus') {
                $summaryForActiveDevice['page_30_plus']++;
            }

            $matchedUrls = is_array($activeLatest?->matched_urls) ? $activeLatest->matched_urls : [];

            $row = [
                'keyword_model' => $keyword,
                'config' => $activeConfig,
                'latest_snapshot' => $activeLatest,
                'ranking' => $ranking,
                'change' => $change,
                'matched_urls_count' => count($matchedUrls),
                'best_url' => $activeLatest?->best_url,
                'best_title' => $activeLatest?->best_title,
                'best_article_id' => $activeLatest?->best_article_id,
                'target_url_rank' => $activeLatest?->target_url_rank,
                'target_url_found' => (bool) ($activeLatest?->target_url_found ?? false),
                'checked_at' => $activeLatest?->checked_at,
                'error_message' => $activeLatest?->error_message,
            ];

            $desktopRanking = SerpRankFormatter::format(
                $desktopLatest?->domain_rank,
                $desktopLatest?->status ?? ($provider['is_configured'] ? null : SerpCheckStatus::ProviderUnconfigured),
                $desktopConfig?->search_depth ?? ManagedKeywordService::DEFAULT_SEARCH_DEPTH,
            );
            $mobileRanking = SerpRankFormatter::format(
                $mobileLatest?->domain_rank,
                $mobileLatest?->status ?? ($provider['is_configured'] ? null : SerpCheckStatus::ProviderUnconfigured),
                $mobileConfig?->search_depth ?? ManagedKeywordService::DEFAULT_SEARCH_DEPTH,
            );

            $compareRow = [
                'keyword_model' => $keyword,
                'desktop_config' => $desktopConfig,
                'mobile_config' => $mobileConfig,
                'desktop_snapshot' => $desktopLatest,
                'mobile_snapshot' => $mobileLatest,
                'desktop_ranking' => $desktopRanking,
                'mobile_ranking' => $mobileRanking,
                'comparison' => SerpRankFormatter::compareDesktopVsMobile($desktopLatest, $mobileLatest),
            ];

            // Apply search / page / status filters
            if ($search !== '' && ! str_contains(mb_strtolower($keyword->keyword), mb_strtolower($search))) {
                continue;
            }

            if ($activeTab !== 'compare') {
                if ($pageFilter !== '' && $ranking['page_bucket'] !== $pageFilter) {
                    continue;
                }
                if ($statusFilter !== '' && $ranking['status_code'] !== $statusFilter) {
                    continue;
                }
            }

            $deviceRows[] = $row;
            $compareRows[] = $compareRow;
        }

        $summaryForActiveDevice['found_desktop'] = $foundDesktop;
        $summaryForActiveDevice['found_mobile'] = $foundMobile;

        $sourceCollection = collect($activeTab === 'compare' ? $compareRows : $deviceRows);
        $totalFiltered = $sourceCollection->count();
        $pageItems = $sourceCollection->slice(($currentPage - 1) * $perPage, $perPage)->values();

        $paginator = new LengthAwarePaginator(
            items: $pageItems,
            total: $totalFiltered,
            perPage: $perPage,
            currentPage: $currentPage,
            options: [
                'path' => $path,
                'query' => $queryParams,
            ]
        );

        return [
            'active_tab' => $activeTab,
            'provider' => $provider,
            'usage' => $usage,
            'summary' => $summaryForActiveDevice,
            'desktop_last_checked' => $desktopLastChecked,
            'mobile_last_checked' => $mobileLastChecked,
            'active_sync' => $activeSync,
            'recent_syncs' => $recentSyncs,
            'rows' => $paginator,
            'total_filtered' => $totalFiltered,
        ];
    }

    /**
     * Build full keyword detail view:
     * - Section 1: SERP Ranking (Desktop tab, Mobile tab, Compare view, all matched URLs, separate trend charts)
     * - Section 2: Google Search Console (strictly separate, optional when connected and data exists)
     *
     * @return array<string, mixed>
     */
    public function getKeywordDetail(ManagedKeyword $keyword, ?GscConnection $gscConnection = null): array
    {
        $keyword->loadMissing(['article:id,title,url', 'trackingConfigurations']);
        $provider = $this->providerManager->summary();

        $desktopConfig = $keyword->configurationFor(SerpDevice::Desktop);
        $mobileConfig = $keyword->configurationFor(SerpDevice::Mobile);

        $desktopHistory = $this->historyForConfiguration($desktopConfig);
        $mobileHistory = $this->historyForConfiguration($mobileConfig);

        $desktopLatest = $desktopHistory->first();
        $desktopPrev = $desktopHistory->get(1);
        $mobileLatest = $mobileHistory->first();
        $mobilePrev = $mobileHistory->get(1);

        $desktopSummary = $this->buildDeviceDetailSummary($desktopConfig, $desktopHistory, $desktopLatest, $desktopPrev, $provider['is_configured']);
        $mobileSummary = $this->buildDeviceDetailSummary($mobileConfig, $mobileHistory, $mobileLatest, $mobilePrev, $provider['is_configured']);

        // Separate GSC lookup by exact query hash — NEVER used as fallback for SERP ranking!
        $gscDetail = null;
        if ($gscConnection !== null && $gscConnection->isConnected() && filled($gscConnection->property_url)) {
            $gscDetail = $this->gscQueryService->getKeywordDetail(
                connection: $gscConnection,
                queryHash: $keyword->keyword_hash,
            );
        }

        $activeSync = SerpSyncHistory::query()
            ->whereIn('status', [SerpSyncHistory::STATUS_QUEUED, SerpSyncHistory::STATUS_RUNNING])
            ->where(function ($q) use ($keyword): void {
                $q->where('managed_keyword_id', $keyword->id)
                    ->orWhereNull('managed_keyword_id');
            })
            ->latest('id')
            ->first();

        return [
            'keyword' => $keyword,
            'provider' => $provider,
            'active_sync' => $activeSync,
            'desktop' => $desktopSummary,
            'mobile' => $mobileSummary,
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
     * @return Collection<int, SerpRankSnapshot>
     */
    private function historyForConfiguration(?KeywordTrackingConfiguration $config): Collection
    {
        if ($config === null) {
            return collect();
        }

        return SerpRankSnapshot::query()
            ->where('tracking_configuration_id', $config->id)
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();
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
        bool $providerConfigured,
    ): array {
        $effectiveStatus = $latest?->status ?? ($providerConfigured ? null : SerpCheckStatus::ProviderUnconfigured);
        $ranking = SerpRankFormatter::format(
            rank: $latest?->domain_rank,
            status: $effectiveStatus,
            depth: $config?->search_depth ?? ManagedKeywordService::DEFAULT_SEARCH_DEPTH,
        );
        $change = SerpRankFormatter::compareSnapshots($latest, $previous);

        $foundRanks = $history
            ->filter(static fn (SerpRankSnapshot $s): bool => $s->status === SerpCheckStatus::Found && $s->domain_rank !== null)
            ->pluck('domain_rank');

        $bestEverRank = $foundRanks->isNotEmpty() ? (int) $foundRanks->min() : null;

        // Chronological order for chart rendering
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
            'matched_urls' => is_array($latest?->matched_urls) ? $latest->matched_urls : [],
            'history' => $history,
            'chart_points' => $chartPoints,
        ];
    }
}
