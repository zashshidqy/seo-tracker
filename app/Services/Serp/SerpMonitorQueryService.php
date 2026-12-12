<?php

namespace App\Services\Serp;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\KeywordSyncHistory;
use App\Models\KeywordTrackingConfiguration;
use App\Models\ManagedKeyword;
use App\Models\ManualSerpResultUrl;
use App\Models\SerpRankSnapshot;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Pure Manual SERP Ranking query service (Rp0, strictly separated from GSC metrics).
 * Never injects GSC Average Position into SERP rankings or merges Desktop & Mobile histories.
 */
class SerpMonitorQueryService
{
    /**
     * Build data for the independent SERP Ranking page (/serp-ranking).
     *
     * @param  array<string, mixed>  $queryParams
     * @return array<string, mixed>
     */
    public function getSerpRankingData(
        string $tab = 'all',
        string $search = '',
        string $pageFilter = '',
        string $statusFilter = '',
        string $historyDevice = 'desktop',
        ?int $selectedKeywordId = null,
        int $perPage = 20,
        int $currentPage = 1,
        string $path = '/serp-ranking',
        array $queryParams = [],
    ): array {
        $activeTab = in_array($tab, ['all', 'desktop', 'mobile', 'history'], true) ? $tab : 'all';
        $normalizedHistDevice = in_array($historyDevice, ['desktop', 'mobile'], true) ? $historyDevice : 'desktop';

        // Audit any legacy non-manual snapshots so they are NEVER shown as organic ranking
        $legacyInvalidCount = SerpRankSnapshot::query()
            ->where(function ($q): void {
                $q->whereNull('source_type')
                    ->orWhere('source_type', '!=', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION);
            })
            ->count();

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

        $desktopLastChecked = SerpRankSnapshot::query()
            ->where('source_type', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION)
            ->where('device', SerpDevice::Desktop->value)
            ->max('checked_at');

        $mobileLastChecked = SerpRankSnapshot::query()
            ->where('source_type', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION)
            ->where('device', SerpDevice::Mobile->value)
            ->max('checked_at');

        $latestGscSyncAt = KeywordSyncHistory::query()
            ->where('status', 'completed')
            ->max('finished_at');

        $foundDesktop = 0;
        $foundMobile = 0;
        $notFoundActive = 0;
        $uncheckedActive = 0;
        $page1Count = 0;
        $page2Count = 0;
        $page3Count = 0;

        $targetDevice = $activeTab === 'mobile' ? SerpDevice::Mobile : SerpDevice::Desktop;
        $deviceRows = [];
        $compareRows = [];

        foreach ($allManaged as $kw) {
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

            if ($kw->is_active) {
                if ($desktopLatest?->status === SerpCheckStatus::Found && $desktopLatest->domain_rank !== null) {
                    $foundDesktop++;
                }
                if ($mobileLatest?->status === SerpCheckStatus::Found && $mobileLatest->domain_rank !== null) {
                    $foundMobile++;
                }
            }

            $activeCfg = $targetDevice === SerpDevice::Mobile ? $mobileCfg : $desktopCfg;
            $activeLatest = $targetDevice === SerpDevice::Mobile ? $mobileLatest : $desktopLatest;
            $activePrev = $targetDevice === SerpDevice::Mobile ? $mobilePrev : $desktopPrev;

            $ranking = SerpRankFormatter::format($activeLatest?->domain_rank, $activeLatest?->status);
            $urls = $this->extractUrlsWithChange($activeLatest, $activePrev);

            // Strict same-URL change: compare Target URL if set, otherwise best article URL if same normalized URL
            $primaryChange = $this->resolvePrimaryArticleChange($kw, $activeLatest, $activePrev, $urls);

            if ($kw->is_active) {
                if ($ranking['status_code'] === SerpCheckStatus::NotFoundWithinLimit->value) {
                    $notFoundActive++;
                } elseif ($ranking['status_code'] === 'unchecked') {
                    $uncheckedActive++;
                } elseif ($ranking['page_bucket'] === 'page_1') {
                    $page1Count++;
                } elseif ($ranking['page_bucket'] === 'page_2') {
                    $page2Count++;
                } elseif ($ranking['page_bucket'] === 'page_3') {
                    $page3Count++;
                }
            }

            // Apply search & status/page filters
            if ($search !== '' && ! str_contains(mb_strtolower($kw->keyword), mb_strtolower($search))) {
                continue;
            }

            if ($statusFilter === 'active' && ! $kw->is_active) {
                continue;
            }
            if ($statusFilter === 'inactive' && $kw->is_active) {
                continue;
            }
            if ($statusFilter === '' && ! $kw->is_active) {
                continue;
            }

            $desktopRanking = SerpRankFormatter::format($desktopLatest?->domain_rank, $desktopLatest?->status);
            $mobileRanking = SerpRankFormatter::format($mobileLatest?->domain_rank, $mobileLatest?->status);
            $desktopUrls = $this->extractUrlsWithChange($desktopLatest, $desktopPrev);
            $mobileUrls = $this->extractUrlsWithChange($mobileLatest, $mobilePrev);

            // Filter by page / status against active tab's device (or either device on 'all' tab)
            if ($pageFilter !== '') {
                $matchesPage = match ($activeTab) {
                    'desktop' => $desktopRanking['page_bucket'] === $pageFilter,
                    'mobile' => $mobileRanking['page_bucket'] === $pageFilter,
                    default => $desktopRanking['page_bucket'] === $pageFilter || $mobileRanking['page_bucket'] === $pageFilter,
                };
                if (! $matchesPage) {
                    continue;
                }
            }

            if (in_array($statusFilter, ['found', 'not_found_within_limit', 'incomplete_check', 'failed', 'unchecked'], true)) {
                $matchesStatus = match ($activeTab) {
                    'desktop' => $desktopRanking['status_code'] === $statusFilter,
                    'mobile' => $mobileRanking['status_code'] === $statusFilter,
                    default => $desktopRanking['status_code'] === $statusFilter || $mobileRanking['status_code'] === $statusFilter,
                };
                if (! $matchesStatus) {
                    continue;
                }
            }

            $googleUrl = GoogleSearchUrlBuilder::build($kw->keyword, $kw->country_code, $kw->language_code);

            // Pick primary displayed article URL (target URL if set, else best URL from desktop or mobile)
            $primaryUrl = $kw->target_url
                ?: ($desktopLatest?->best_url ?: $mobileLatest?->best_url);
            $primaryTitle = $kw->article?->title
                ?: ($desktopLatest?->best_title ?: $mobileLatest?->best_title);
            $primaryArticleId = $kw->article_id
                ?: ($desktopLatest?->best_article_id ?: $mobileLatest?->best_article_id);
            $latestAnyCheckedAt = $desktopLatest?->checked_at && $mobileLatest?->checked_at
                ? ($desktopLatest->checked_at->gt($mobileLatest->checked_at) ? $desktopLatest->checked_at : $mobileLatest->checked_at)
                : ($desktopLatest?->checked_at ?? $mobileLatest?->checked_at);

            $deviceRows[] = [
                'keyword_model' => $kw,
                'google_search_url' => $googleUrl,
                'config' => $activeCfg,
                'latest_snapshot' => $activeLatest,
                'ranking' => $ranking,
                'desktop_snapshot' => $desktopLatest,
                'mobile_snapshot' => $mobileLatest,
                'desktop_ranking' => $desktopRanking,
                'mobile_ranking' => $mobileRanking,
                'combined_page_label' => SerpRankFormatter::formatCombinedPageLabel($desktopRanking, $mobileRanking),
                'comparison' => SerpRankFormatter::compareDesktopVsMobile($desktopLatest, $mobileLatest),
                'primary_url' => $primaryUrl,
                'primary_title' => $primaryTitle,
                'primary_article_id' => $primaryArticleId,
                'desktop_urls' => $desktopUrls,
                'mobile_urls' => $mobileUrls,
                'urls' => $urls,
                'change' => $primaryChange,
                'checked_at' => $activeTab === 'all' ? $latestAnyCheckedAt : $activeLatest?->checked_at,
            ];
        }

        $sourceCollection = collect($deviceRows);
        $rowsPaginator = new LengthAwarePaginator(
            items: $sourceCollection->slice(($currentPage - 1) * $perPage, $perPage)->values(),
            total: $sourceCollection->count(),
            perPage: $perPage,
            currentPage: $currentPage,
            options: ['path' => $path, 'query' => $queryParams]
        );

        // History tab (strictly separated by device: desktop OR mobile)
        $historyQuery = SerpRankSnapshot::query()
            ->with(['managedKeyword:id,keyword,target_url', 'recorder:id,name', 'resultUrls.article:id,title'])
            ->where('source_type', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION)
            ->where('device', $normalizedHistDevice)
            ->orderByDesc('checked_at')
            ->orderByDesc('id');

        if ($selectedKeywordId !== null) {
            $historyQuery->where('managed_keyword_id', $selectedKeywordId);
        }
        if ($search !== '' && $activeTab === 'history') {
            $historyQuery->whereHas('managedKeyword', static fn ($q) => $q->where('keyword', 'like', '%'.$search.'%'));
        }

        $historyPaginator = $historyQuery->paginate($perPage, ['*'], 'history_page')->withQueryString();
        $historyPaginator->setCollection($this->attachPreviousChangeToHistoryPage($historyPaginator->getCollection()));

        $latestAnyManual = $desktopLastChecked && $mobileLastChecked
            ? max($desktopLastChecked, $mobileLastChecked)
            : ($desktopLastChecked ?? $mobileLastChecked);

        $needsManualReminder = $activeKeywords->isNotEmpty() && (
            $latestAnyManual === null
            || now()->subDays(7)->gt($latestAnyManual)
        );

        return [
            'active_tab' => $activeTab,
            'history_device' => $normalizedHistDevice,
            'summary' => [
                'total_active' => $activeKeywords->count(),
                'total_all' => $allManaged->count(),
                'found_desktop' => $foundDesktop,
                'found_mobile' => $foundMobile,
                'not_found' => $notFoundActive,
                'unchecked' => $uncheckedActive,
                'page_1' => $page1Count,
                'page_2' => $page2Count,
                'page_3' => $page3Count,
                'desktop_last_checked' => $desktopLastChecked,
                'mobile_last_checked' => $mobileLastChecked,
                'gsc_last_sync' => $latestGscSyncAt,
                'needs_manual_reminder' => $needsManualReminder,
                'legacy_invalid_count' => $legacyInvalidCount,
            ],
            'rows' => $rowsPaginator,
            'history_rows' => $historyPaginator,
            'active_keywords_list' => $activeKeywords,
        ];
    }

    /**
     * Build detail view for a single managed keyword (pure SERP manual observation; NO GSC metrics mixed in).
     *
     * @return array<string, mixed>
     */
    public function getKeywordDetail(ManagedKeyword $keyword): array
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

        return [
            'keyword' => $keyword,
            'google_search_url' => GoogleSearchUrlBuilder::build($keyword->keyword, $keyword->country_code, $keyword->language_code),
            'desktop' => $this->buildDeviceDetailSummary($keyword, $desktopConfig, $desktopHistory, $desktopLatest, $desktopPrev),
            'mobile' => $this->buildDeviceDetailSummary($keyword, $mobileConfig, $mobileHistory, $mobileLatest, $mobilePrev),
            'comparison' => SerpRankFormatter::compareDesktopVsMobile($desktopLatest, $mobileLatest),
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
            ->with(['resultUrls.article:id,title'])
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
                ->with('resultUrls')
                ->where('tracking_configuration_id', $snap->tracking_configuration_id)
                ->where('source_type', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION)
                ->where('country_code', $snap->country_code)
                ->where('language_code', $snap->language_code)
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

            $urlsWithChange = $this->extractUrlsWithChange($snap, $previous);

            return [
                'snapshot' => $snap,
                'ranking' => SerpRankFormatter::format($snap->domain_rank, $snap->status, $snap->search_depth),
                'urls' => $urlsWithChange,
                'change' => SerpRankFormatter::compareSnapshots($snap, $previous),
            ];
        });
    }

    /**
     * Extract recorded URLs from a snapshot and compute per-URL rank change strictly against the SAME normalized URL
     * in the previous snapshot of the same configuration/device/country/language/method.
     *
     * @return list<array{
     *     position: int,
     *     url: string,
     *     normalized_url: string,
     *     title: string,
     *     article_id: ?int,
     *     article_title: ?string,
     *     is_best: bool,
     *     is_target: bool,
     *     change: array{status: string, label: string, delta: ?int, badge_variant: string}
     * }>
     */
    private function extractUrlsWithChange(?SerpRankSnapshot $current, ?SerpRankSnapshot $previous): array
    {
        if ($current === null || $current->status !== SerpCheckStatus::Found) {
            return [];
        }

        $sameScope = $previous !== null
            && $previous->tracking_configuration_id === $current->tracking_configuration_id
            && $previous->device === $current->device
            && $previous->country_code === $current->country_code
            && $previous->language_code === $current->language_code
            && $previous->source_type === $current->source_type;

        $prevByNormUrl = [];
        if ($sameScope && $previous->status === SerpCheckStatus::Found) {
            if ($previous->relationLoaded('resultUrls') && $previous->resultUrls->isNotEmpty()) {
                foreach ($previous->resultUrls as $prevRow) {
                    $prevByNormUrl[$prevRow->normalized_url] = (int) $prevRow->position;
                }
            } elseif (is_array($previous->matched_urls)) {
                foreach ($previous->matched_urls as $prevRow) {
                    if (isset($prevRow['normalized_url'], $prevRow['position'])) {
                        $prevByNormUrl[(string) $prevRow['normalized_url']] = (int) $prevRow['position'];
                    }
                }
            }
        }

        $rows = [];
        if ($current->relationLoaded('resultUrls') && $current->resultUrls->isNotEmpty()) {
            foreach ($current->resultUrls as $row) {
                /** @var ManualSerpResultUrl $row */
                $prevPos = $prevByNormUrl[$row->normalized_url] ?? null;
                $rows[] = [
                    'position' => (int) $row->position,
                    'url' => (string) $row->url,
                    'normalized_url' => (string) $row->normalized_url,
                    'title' => (string) ($row->title ?? ''),
                    'article_id' => $row->article_id,
                    'article_title' => $row->article?->title,
                    'is_best' => (bool) $row->is_best,
                    'is_target' => (bool) $row->is_target,
                    'change' => SerpRankFormatter::compareSameArticleUrl((int) $row->position, $prevPos),
                ];
            }

            return $rows;
        }

        if (is_array($current->matched_urls)) {
            foreach ($current->matched_urls as $row) {
                if (! is_array($row) || ! isset($row['position'], $row['url'])) {
                    continue;
                }
                $norm = (string) ($row['normalized_url'] ?? $row['url']);
                $prevPos = $prevByNormUrl[$norm] ?? null;
                $rows[] = [
                    'position' => (int) $row['position'],
                    'url' => (string) $row['url'],
                    'normalized_url' => $norm,
                    'title' => (string) ($row['title'] ?? ''),
                    'article_id' => $row['article_id'] ?? null,
                    'article_title' => $row['article_title'] ?? null,
                    'is_best' => (bool) ($row['is_best'] ?? false),
                    'is_target' => (bool) ($row['is_target'] ?? false),
                    'change' => SerpRankFormatter::compareSameArticleUrl((int) $row['position'], $prevPos),
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $urls
     * @return array{status: string, label: string, delta: ?int, badge_variant: string}
     */
    private function resolvePrimaryArticleChange(
        ManagedKeyword $kw,
        ?SerpRankSnapshot $latest,
        ?SerpRankSnapshot $prev,
        array $urls,
    ): array {
        if ($latest === null) {
            return SerpRankFormatter::compareSnapshots(null, null);
        }

        if ($latest->status !== SerpCheckStatus::Found) {
            return SerpRankFormatter::compareSnapshots($latest, $prev);
        }

        if ($kw->target_url !== null) {
            $targetRow = collect($urls)->first(static fn (array $r): bool => (bool) ($r['is_target'] ?? false));
            if ($targetRow !== null) {
                return $targetRow['change'];
            }

            return [
                'status' => 'not_found',
                'label' => 'Target URL tidak ditemukan',
                'delta' => null,
                'badge_variant' => 'neutral',
            ];
        }

        if ($urls !== []) {
            return $urls[0]['change'];
        }

        return SerpRankFormatter::compareSnapshots($latest, $prev);
    }

    /**
     * @param  Collection<int, SerpRankSnapshot>  $history
     * @return array<string, mixed>
     */
    private function buildDeviceDetailSummary(
        ManagedKeyword $kw,
        ?KeywordTrackingConfiguration $config,
        Collection $history,
        ?SerpRankSnapshot $latest,
        ?SerpRankSnapshot $previous,
    ): array {
        $ranking = SerpRankFormatter::format($latest?->domain_rank, $latest?->status);
        $matchedUrls = $this->extractUrlsWithChange($latest, $previous);
        $change = $this->resolvePrimaryArticleChange($kw, $latest, $previous, $matchedUrls);

        $foundRanks = $history
            ->filter(static fn (SerpRankSnapshot $s): bool => $s->status === SerpCheckStatus::Found && $s->domain_rank !== null)
            ->pluck('domain_rank');

        $bestEverRank = $foundRanks->isNotEmpty() ? (int) $foundRanks->min() : null;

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
