<?php

namespace App\Services\Keywords;

use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use App\Enums\SyncStatus;
use App\Models\Article;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\KeywordCompetitor;
use App\Models\KeywordInventoryItem;
use App\Models\KeywordPageAppearance;
use App\Models\User;
use App\Models\Website;
use App\Services\Serp\SerpDomainClassifier;
use Illuminate\Support\Facades\DB;

class KeywordInventoryService
{
    public static function detectSearchIntent(string $keyword): string
    {
        $kw = mb_strtolower(trim($keyword), 'UTF-8');
        if (preg_match('/\b(beli|order|pesan|harga|biaya|tarif|jasa|sewa|paket|daftar|download|login|promo)\b/u', $kw) === 1) {
            return 'transactional';
        }
        if (preg_match('/\b(terbaik|rekomendasi|perbandingan|vs|review|ulasan|vendor|agensi|konsultan)\b/u', $kw) === 1) {
            return 'commercial';
        }
        if (preg_match('/\b(cara|apa itu|panduan|tips|tutorial|contoh|pengertian|kenapa|mengapa|bagaimana)\b/u', $kw) === 1) {
            return 'informational';
        }

        return 'informational';
    }

    /**
     * Synchronize keywords for a single website from verified, free official sources:
     * 1. Google Search Console API (or Manual CSV) performance rows belonging to this website/property.
     * 2. Existing article focus keywords belonging to this website (internal analysis).
     * Never fabricates GSC numbers and never mixes data across websites.
     *
     * @return array{synced_gsc: int, synced_internal: int}
     */
    public function syncForWebsite(Website $website, ?User $actor = null): array
    {
        $syncedGsc = 0;
        $syncedInternal = 0;

        DB::transaction(function () use ($website, $actor, &$syncedGsc, &$syncedInternal): void {
            // 1. Official GSC Query rows scoped strictly to this website
            $candidateRuns = GscSyncRun::query()
                ->whereIn('status', [SyncStatus::Completed->value, SyncStatus::Partial->value])
                ->where(function ($q) use ($website): void {
                    $q->where('website_id', $website->id);
                    if (filled($website->gsc_property_url)) {
                        $q->orWhere('property_url', $website->gsc_property_url);
                    }
                })
                ->latest('id')
                ->limit(15)
                ->get();

            $latestQueryRun = $candidateRuns->first(static function (GscSyncRun $run): bool {
                $schema = is_array($run->dimension_schema) ? $run->dimension_schema : [];

                return in_array('query', $schema, true);
            });

            $latestQueryPageRun = $candidateRuns->first(static function (GscSyncRun $run): bool {
                $schema = is_array($run->dimension_schema) ? $run->dimension_schema : [];

                return in_array('query', $schema, true) && in_array('page', $schema, true);
            });

            $articlesByHash = Article::query()
                ->where('website_id', $website->id)
                ->get(['id', 'title', 'normalized_url', 'focus_keyword'])
                ->keyBy(static fn (Article $a): string => KeywordPageAppearance::hashUrl((string) $a->normalized_url));

            $classifier = app(SerpDomainClassifier::class);

            if ($latestQueryRun !== null) {
                $sourceEnum = ($latestQueryRun->source ?? 'gsc_api') === 'csv_import'
                    ? KeywordDataSource::CsvImport
                    : KeywordDataSource::Gsc;

                /** @var array<string, array{keyword: string, clicks: int, impressions: int, pos_num: float, pos_den: int, page_url: ?string, pages: array<string, array{url: string, clicks: int, impressions: int, pos_num: float, pos_den: int}>}> $aggregated */
                $aggregated = [];

                GscPerformanceRow::query()
                    ->where('sync_run_id', $latestQueryRun->id)
                    ->orderBy('id')
                    ->chunkById(500, function ($chunk) use (&$aggregated): void {
                        foreach ($chunk as $row) {
                            $schema = is_array($row->dimension_schema) ? array_values($row->dimension_schema) : [];
                            $dims = is_array($row->dimensions) ? $row->dimensions : [];
                            $map = [];

                            if (array_is_list($dims)) {
                                foreach ($schema as $idx => $key) {
                                    $map[(string) $key] = isset($dims[$idx]) ? (string) $dims[$idx] : '';
                                }
                            } else {
                                foreach ($dims as $k => $v) {
                                    $map[(string) $k] = (string) $v;
                                }
                            }

                            $kw = trim((string) ($map['query'] ?? ''));
                            if ($kw === '') {
                                continue;
                            }

                            $hash = KeywordInventoryItem::hashKeyword($kw);
                            if (! isset($aggregated[$hash])) {
                                $aggregated[$hash] = [
                                    'keyword' => $kw,
                                    'clicks' => 0,
                                    'impressions' => 0,
                                    'pos_num' => 0.0,
                                    'pos_den' => 0,
                                    'page_url' => null,
                                    'pages' => [],
                                ];
                            }

                            $clicks = (int) ($row->clicks ?? 0);
                            $impressions = (int) ($row->impressions ?? 0);
                            $aggregated[$hash]['clicks'] += $clicks;
                            $aggregated[$hash]['impressions'] += $impressions;

                            if ($row->position !== null && $impressions > 0) {
                                $aggregated[$hash]['pos_num'] += ((float) $row->position * $impressions);
                                $aggregated[$hash]['pos_den'] += $impressions;
                            }

                            $page = trim((string) ($map['page'] ?? ''));
                            if ($page !== '') {
                                if ($aggregated[$hash]['page_url'] === null) {
                                    $aggregated[$hash]['page_url'] = $page;
                                }
                                $pHash = KeywordPageAppearance::hashUrl($page);
                                if (! isset($aggregated[$hash]['pages'][$pHash])) {
                                    $aggregated[$hash]['pages'][$pHash] = [
                                        'url' => $page,
                                        'clicks' => 0,
                                        'impressions' => 0,
                                        'pos_num' => 0.0,
                                        'pos_den' => 0,
                                    ];
                                }
                                $aggregated[$hash]['pages'][$pHash]['clicks'] += $clicks;
                                $aggregated[$hash]['pages'][$pHash]['impressions'] += $impressions;
                                if ($row->position !== null && $impressions > 0) {
                                    $aggregated[$hash]['pages'][$pHash]['pos_num'] += ((float) $row->position * $impressions);
                                    $aggregated[$hash]['pages'][$pHash]['pos_den'] += $impressions;
                                }
                            }
                        }
                    });

                // If query+page run is separate from latest query run, enrich ALL own pages appearing for each keyword in chunks
                if ($latestQueryPageRun !== null && $latestQueryPageRun->id !== $latestQueryRun->id) {
                    GscPerformanceRow::query()
                        ->where('sync_run_id', $latestQueryPageRun->id)
                        ->orderBy('id')
                        ->chunkById(500, function ($chunk) use (&$aggregated): void {
                            foreach ($chunk as $row) {
                                $schema = is_array($row->dimension_schema) ? array_values($row->dimension_schema) : [];
                                $dims = is_array($row->dimensions) ? $row->dimensions : [];
                                $map = [];
                                if (array_is_list($dims)) {
                                    foreach ($schema as $idx => $key) {
                                        $map[(string) $key] = isset($dims[$idx]) ? (string) $dims[$idx] : '';
                                    }
                                } else {
                                    foreach ($dims as $k => $v) {
                                        $map[(string) $k] = (string) $v;
                                    }
                                }
                                $kw = trim((string) ($map['query'] ?? ''));
                                $page = trim((string) ($map['page'] ?? ''));
                                if ($kw === '' || $page === '') {
                                    continue;
                                }
                                $hash = KeywordInventoryItem::hashKeyword($kw);
                                if (! isset($aggregated[$hash])) {
                                    continue;
                                }
                                if ($aggregated[$hash]['page_url'] === null) {
                                    $aggregated[$hash]['page_url'] = $page;
                                }
                                $pHash = KeywordPageAppearance::hashUrl($page);
                                if (! isset($aggregated[$hash]['pages'][$pHash])) {
                                    $aggregated[$hash]['pages'][$pHash] = [
                                        'url' => $page,
                                        'clicks' => 0,
                                        'impressions' => 0,
                                        'pos_num' => 0.0,
                                        'pos_den' => 0,
                                    ];
                                }
                                $clicks = (int) ($row->clicks ?? 0);
                                $impressions = (int) ($row->impressions ?? 0);
                                $aggregated[$hash]['pages'][$pHash]['clicks'] += $clicks;
                                $aggregated[$hash]['pages'][$pHash]['impressions'] += $impressions;
                                if ($row->position !== null && $impressions > 0) {
                                    $aggregated[$hash]['pages'][$pHash]['pos_num'] += ((float) $row->position * $impressions);
                                    $aggregated[$hash]['pages'][$pHash]['pos_den'] += $impressions;
                                }
                            }
                        });
                }

                foreach (array_slice($aggregated, 0, 500, true) as $hash => $entry) {
                    $clicks = $entry['clicks'];
                    $impressions = $entry['impressions'];
                    $ctr = $impressions > 0 ? round($clicks / $impressions, 6) : null;
                    $avgPos = $entry['pos_den'] > 0 ? round($entry['pos_num'] / $entry['pos_den'], 2) : null;

                    $existing = KeywordInventoryItem::query()
                        ->where('website_id', $website->id)
                        ->where('keyword_hash', $hash)
                        ->first();

                    $newPeriodEnd = $latestQueryRun->end_date?->toDateString();
                    $shouldSnapshotPrevious = $existing !== null
                        && ($existing->clicks !== null || $existing->avg_position !== null)
                        && ($existing->period_end?->toDateString() !== $newPeriodEnd || $existing->clicks !== $clicks || $existing->avg_position !== $avgPos);

                    $payload = [
                        'company_id' => $website->company_id,
                        'keyword' => $entry['keyword'],
                        'search_intent' => $existing?->search_intent ?: self::detectSearchIntent($entry['keyword']),
                        'page_url' => $entry['page_url'] ?: $existing?->page_url,
                        'data_source' => $sourceEnum,
                        'clicks' => $clicks,
                        'impressions' => $impressions,
                        'ctr' => $ctr,
                        'avg_position' => $avgPos,
                        'period_start' => $latestQueryRun->start_date?->toDateString(),
                        'period_end' => $newPeriodEnd,
                        'last_synced_at' => now(),
                    ];

                    if ($shouldSnapshotPrevious && $existing !== null) {
                        $payload['previous_clicks'] = $existing->clicks;
                        $payload['previous_impressions'] = $existing->impressions;
                        $payload['previous_avg_position'] = $existing->avg_position;
                    }

                    if ($existing !== null) {
                        $existing->update($payload);
                        $itemModel = $existing;
                    } else {
                        $itemModel = KeywordInventoryItem::query()->create([
                            ...$payload,
                            'website_id' => $website->id,
                            'keyword_hash' => $hash,
                            'category' => KeywordCategory::Uncategorized,
                            'status' => 'active',
                            'created_by' => $actor?->id,
                        ]);
                    }

                    // Persist ALL own-website pages appearing for this keyword in GSC (completely independent of Yoast Focus Keyphrase!)
                    foreach ($entry['pages'] as $pHash => $pageEntry) {
                        $article = $articlesByHash->get($pHash);
                        $focusKw = $article?->focus_keyword;
                        $matchesFocus = filled($focusKw)
                            && mb_strtolower(trim((string) $focusKw), 'UTF-8') === mb_strtolower(trim($entry['keyword']), 'UTF-8');
                        $pImpr = $pageEntry['impressions'];
                        $pClicks = $pageEntry['clicks'];
                        $pCtr = $pImpr > 0 ? round($pClicks / $pImpr, 6) : null;
                        $pAvg = $pageEntry['pos_den'] > 0 ? round($pageEntry['pos_num'] / $pageEntry['pos_den'], 2) : null;

                        $existingApp = KeywordPageAppearance::query()
                            ->where('keyword_inventory_item_id', $itemModel->id)
                            ->where('normalized_url_hash', $pHash)
                            ->first();

                        $mergedSource = $existingApp && in_array($existingApp->source, ['serp', 'both'], true) ? 'both' : 'gsc';

                        KeywordPageAppearance::query()->updateOrCreate(
                            [
                                'keyword_inventory_item_id' => $itemModel->id,
                                'normalized_url_hash' => $pHash,
                            ],
                            [
                                'company_id' => $website->company_id,
                                'website_id' => $website->id,
                                'article_id' => $article?->id ?? $existingApp?->article_id,
                                'url' => $pageEntry['url'],
                                'page_title' => $article?->title ?? $existingApp?->page_title,
                                'page_type' => $classifier->detectPageType($pageEntry['url']),
                                'source' => $mergedSource,
                                'gsc_clicks' => $pClicks,
                                'gsc_impressions' => $pImpr,
                                'gsc_ctr' => $pCtr,
                                'gsc_avg_position' => $pAvg,
                                'has_matching_focus_keyword' => $matchesFocus,
                                'focus_keyword' => $focusKw,
                                'last_seen_at' => now(),
                            ]
                        );
                    }

                    $ownPagesTotal = KeywordPageAppearance::query()
                        ->where('keyword_inventory_item_id', $itemModel->id)
                        ->count();
                    if ($ownPagesTotal !== (int) $itemModel->own_pages_count) {
                        $itemModel->update(['own_pages_count' => $ownPagesTotal]);
                    }

                    $syncedGsc++;
                }
            }

            // 2. Internal article keywords scoped strictly to this website
            $articles = Article::query()
                ->where('website_id', $website->id)
                ->where('is_active', true)
                ->whereNotNull('focus_keyword')
                ->where('focus_keyword', '!=', '')
                ->get(['id', 'title', 'focus_keyword', 'normalized_url']);

            foreach ($articles as $article) {
                $kw = trim((string) $article->focus_keyword);
                if ($kw === '') {
                    continue;
                }

                $hash = KeywordInventoryItem::hashKeyword($kw);
                $existing = KeywordInventoryItem::query()
                    ->where('website_id', $website->id)
                    ->where('keyword_hash', $hash)
                    ->first();

                if ($existing !== null) {
                    if ($existing->article_id === null || blank($existing->page_url)) {
                        $existing->update([
                            'article_id' => $existing->article_id ?? $article->id,
                            'page_url' => $existing->page_url ?: $article->normalized_url,
                        ]);
                    }
                    $itemModel = $existing;
                } else {
                    $itemModel = KeywordInventoryItem::query()->create([
                        'company_id' => $website->company_id,
                        'website_id' => $website->id,
                        'article_id' => $article->id,
                        'keyword' => $kw,
                        'keyword_hash' => $hash,
                        'page_url' => $article->normalized_url,
                        'category' => KeywordCategory::Uncategorized,
                        'status' => 'active',
                        'data_source' => KeywordDataSource::InternalAnalysis,
                        'last_synced_at' => now(),
                        'created_by' => $actor?->id,
                    ]);
                    $syncedInternal++;
                }

                // Ensure linked internal article is recorded in KeywordPageAppearance so Own Pages is never falsely 0
                if (filled($article->normalized_url)) {
                    $pHash = KeywordPageAppearance::hashUrl((string) $article->normalized_url);
                    $existingApp = KeywordPageAppearance::query()
                        ->where('keyword_inventory_item_id', $itemModel->id)
                        ->where('normalized_url_hash', $pHash)
                        ->first();

                    KeywordPageAppearance::query()->updateOrCreate(
                        [
                            'keyword_inventory_item_id' => $itemModel->id,
                            'normalized_url_hash' => $pHash,
                        ],
                        [
                            'company_id' => $website->company_id,
                            'website_id' => $website->id,
                            'article_id' => $article->id,
                            'url' => (string) $article->normalized_url,
                            'page_title' => $article->title ?: $existingApp?->page_title,
                            'page_type' => $classifier->detectPageType((string) $article->normalized_url),
                            'source' => $existingApp?->source ?: 'internal',
                            'has_matching_focus_keyword' => true,
                            'focus_keyword' => $kw,
                            'last_seen_at' => $existingApp?->last_seen_at ?? now(),
                        ]
                    );

                    $ownPagesTotal = KeywordPageAppearance::query()
                        ->where('keyword_inventory_item_id', $itemModel->id)
                        ->count();
                    if ($ownPagesTotal !== (int) $itemModel->own_pages_count) {
                        $itemModel->update(['own_pages_count' => $ownPagesTotal]);
                    }
                }
            }
        });

        return [
            'synced_gsc' => $syncedGsc,
            'synced_internal' => $syncedInternal,
        ];
    }

    /**
     * Compute real overview metrics for a single website strictly from actual stored data.
     *
     * @return array{
     *     total: int,
     *     with_clicks: int,
     *     with_impressions: int,
     *     rising: int,
     *     declining: int,
     *     without_fresh_data: int
     * }
     */
    public function overviewStats(Website $website): array
    {
        $all = KeywordInventoryItem::query()
            ->where('website_id', $website->id)
            ->get(['clicks', 'previous_clicks', 'impressions', 'avg_position', 'previous_avg_position', 'last_synced_at']);

        $total = $all->count();
        $withClicks = 0;
        $withImpressions = 0;
        $rising = 0;
        $declining = 0;
        $withoutFreshData = 0;

        foreach ($all as $item) {
            if (($item->clicks ?? 0) > 0) {
                $withClicks++;
            }
            if (($item->impressions ?? 0) > 0) {
                $withImpressions++;
            }
            if ($item->last_synced_at === null || ($item->clicks === null && $item->impressions === null)) {
                $withoutFreshData++;
            }

            $clickImproved = $item->previous_clicks !== null && $item->clicks !== null && $item->clicks > $item->previous_clicks;
            $clickDropped = $item->previous_clicks !== null && $item->clicks !== null && $item->clicks < $item->previous_clicks;
            $posImproved = $item->previous_avg_position !== null && $item->avg_position !== null && ($item->avg_position < $item->previous_avg_position - 0.5);
            $posDropped = $item->previous_avg_position !== null && $item->avg_position !== null && ($item->avg_position > $item->previous_avg_position + 0.5);

            if ($clickImproved || (! $clickDropped && $posImproved)) {
                $rising++;
            } elseif ($clickDropped || $posDropped) {
                $declining++;
            }
        }

        return [
            'total' => $total,
            'with_clicks' => $withClicks,
            'with_impressions' => $withImpressions,
            'rising' => $rising,
            'declining' => $declining,
            'without_fresh_data' => $withoutFreshData,
        ];
    }

    /**
     * Multi-property GSC comparison ONLY across websites the user genuinely has access to.
     * Never exposes unauthorized websites and never labels unlinked properties as competitors.
     *
     * @return list<array{
     *     website_name: string,
     *     domain: string,
     *     property_url: ?string,
     *     data_source: string,
     *     clicks: ?int,
     *     impressions: ?int,
     *     ctr: ?float,
     *     avg_position: ?float,
     *     period_label: string
     * }>
     */
    public function multiPropertyComparison(User $user, KeywordInventoryItem $item): array
    {
        $accessibleWebsiteIds = Website::query()
            ->accessibleBy($user)
            ->where('id', '!=', $item->website_id)
            ->pluck('id')
            ->all();

        if ($accessibleWebsiteIds === []) {
            return [];
        }

        $peerItems = KeywordInventoryItem::query()
            ->with('website:id,name,domain,gsc_property_url')
            ->whereIn('website_id', $accessibleWebsiteIds)
            ->where('keyword_hash', $item->keyword_hash)
            ->where(function ($q): void {
                $q->whereNotNull('clicks')->orWhereNotNull('impressions');
            })
            ->get();

        return $peerItems->map(static function (KeywordInventoryItem $peer): array {
            $period = ($peer->period_start && $peer->period_end)
                ? $peer->period_start->format('d M Y').' – '.$peer->period_end->format('d M Y')
                : 'Belum ada periode';

            return [
                'website_name' => (string) ($peer->website?->name ?? 'Website'),
                'domain' => (string) ($peer->website?->domain ?? '—'),
                'property_url' => $peer->website?->gsc_property_url,
                'data_source' => $peer->data_source->label(),
                'clicks' => $peer->clicks,
                'impressions' => $peer->impressions,
                'ctr' => $peer->ctr,
                'avg_position' => $peer->avg_position,
                'period_label' => $period,
            ];
        })->all();
    }

    /**
     * @param  array{keyword: string, category?: string, article_id?: ?int, page_url?: ?string, status?: string}  $data
     */
    public function addManualKeyword(Website $website, User $actor, array $data): KeywordInventoryItem
    {
        $keyword = trim((string) $data['keyword']);
        $hash = KeywordInventoryItem::hashKeyword($keyword);
        $articleId = ! empty($data['article_id']) ? (int) $data['article_id'] : null;

        if ($articleId !== null) {
            $article = Article::query()->where('website_id', $website->id)->find($articleId);
            $articleId = $article?->id;
        }

        return KeywordInventoryItem::query()->updateOrCreate(
            ['website_id' => $website->id, 'keyword_hash' => $hash],
            [
                'keyword' => $keyword,
                'article_id' => $articleId,
                'page_url' => filled($data['page_url'] ?? null) ? trim((string) $data['page_url']) : null,
                'category' => KeywordCategory::tryFrom((string) ($data['category'] ?? '')) ?? KeywordCategory::Uncategorized,
                'status' => (string) ($data['status'] ?? 'active'),
                'data_source' => KeywordDataSource::Manual,
                'created_by' => $actor->id,
            ]
        );
    }

    /**
     * @param  array{competitor_domain: string, competitor_name?: ?string, relevance_status?: ?string, competitor_url?: ?string, notes?: ?string}  $data
     */
    public function addManualCompetitor(
        Website $website,
        KeywordInventoryItem $item,
        User $actor,
        array $data,
    ): KeywordCompetitor {
        $domain = $this->normalizeCompetitorDomain((string) $data['competitor_domain']);
        $relevance = in_array((string) ($data['relevance_status'] ?? ''), ['high', 'medium', 'low', 'monitoring'], true)
            ? (string) $data['relevance_status']
            : 'medium';

        return KeywordCompetitor::query()->create([
            'website_id' => $website->id,
            'keyword_inventory_item_id' => $item->id,
            'provider' => 'manual',
            'competitor_domain' => $domain,
            'competitor_name' => filled($data['competitor_name'] ?? null) ? trim((string) $data['competitor_name']) : null,
            'relevance_status' => $relevance,
            'competitor_url' => filled($data['competitor_url'] ?? null) ? trim((string) $data['competitor_url']) : null,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            'checked_at' => now(),
            'created_by' => $actor->id,
        ]);
    }

    /**
     * @param  array{competitor_domain: string, competitor_name?: ?string, relevance_status?: ?string, competitor_url?: ?string, notes?: ?string}  $data
     */
    public function updateManualCompetitor(KeywordCompetitor $competitor, array $data): KeywordCompetitor
    {
        $domain = $this->normalizeCompetitorDomain((string) $data['competitor_domain']);
        $relevance = in_array((string) ($data['relevance_status'] ?? ''), ['high', 'medium', 'low', 'monitoring'], true)
            ? (string) $data['relevance_status']
            : ($competitor->relevance_status ?? 'medium');

        $competitor->update([
            'competitor_domain' => $domain,
            'competitor_name' => filled($data['competitor_name'] ?? null) ? trim((string) $data['competitor_name']) : null,
            'relevance_status' => $relevance,
            'competitor_url' => filled($data['competitor_url'] ?? null) ? trim((string) $data['competitor_url']) : null,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            'checked_at' => now(),
        ]);

        return $competitor->fresh();
    }

    private function normalizeCompetitorDomain(string $raw): string
    {
        $domain = strtolower(trim($raw));
        $domain = preg_replace('#^https?://#', '', $domain) ?? $domain;

        return explode('/', $domain)[0];
    }
}
