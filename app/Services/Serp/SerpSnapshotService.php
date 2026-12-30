<?php

namespace App\Services\Serp;

use App\Models\Article;
use App\Models\KeywordInventoryItem;
use App\Models\KeywordPageAppearance;
use App\Models\KeywordSerpResult;
use App\Models\KeywordSerpSnapshot;
use Illuminate\Support\Facades\DB;

class SerpSnapshotService
{
    public function __construct(
        private readonly SerpProviderManager $providerManager,
        private readonly SerpProviderConfigService $config,
        private readonly SerpDomainClassifier $classifier,
    ) {}

    /**
     * Refresh SERP snapshot for a keyword via the configured authorized SERP provider.
     * Enforces monthly quota, never fabricates results, and never cuts quota on unconfigured/failed calls.
     *
     * @return array{ok: bool, snapshot: ?KeywordSerpSnapshot, message: string}
     */
    public function captureFromProvider(
        KeywordInventoryItem $item,
        string $country = 'ID',
        string $language = 'id',
        string $device = 'desktop',
        ?int $limit = null,
        ?string $location = null,
    ): array {
        $provider = $this->providerManager->activeProvider();
        if (! $provider->isConfigured()) {
            return [
                'ok' => false,
                'snapshot' => null,
                'message' => 'SERP provider belum dikonfigurasi. Data kompetitor dan posisi organik snapshot belum tersedia.',
            ];
        }

        if (! $this->config->hasRemainingQuota()) {
            return [
                'ok' => false,
                'snapshot' => null,
                'message' => 'Batas penggunaan bulanan SERP API telah tercapai. Hubungi Master Admin untuk menaikkan kuota.',
            ];
        }

        $resultsLimit = $limit ?? $this->config->defaultResultsLimit();
        $response = $provider->search(
            keyword: $item->keyword,
            country: $country,
            language: $language,
            device: $device,
            limit: $resultsLimit,
            location: $location,
        );

        if (! $response['ok']) {
            $failedSnapshot = KeywordSerpSnapshot::query()->create([
                'company_id' => $item->company_id ?? $item->website?->company_id,
                'website_id' => $item->website_id,
                'keyword_inventory_item_id' => $item->id,
                'provider' => $response['provider'],
                'search_engine' => 'google',
                'country' => strtoupper($country),
                'language' => strtolower($language),
                'location' => $location,
                'device' => $device,
                'results_limit' => $resultsLimit,
                'status' => 'failed',
                'error_message' => $response['message'],
                'checked_at' => now(),
            ]);

            return [
                'ok' => false,
                'snapshot' => $failedSnapshot,
                'message' => $response['message'],
            ];
        }

        // Only record quota usage on valid successful transaction
        $this->config->recordUsage(1);

        $snapshot = $this->persistSnapshotResults(
            item: $item,
            providerKey: $response['provider'],
            results: $response['results'],
            country: $country,
            language: $language,
            device: $device,
            resultsLimit: $resultsLimit,
            location: $location,
        );

        return [
            'ok' => true,
            'snapshot' => $snapshot,
            'message' => "SERP snapshot berhasil diperbarui ({$snapshot->own_pages_count} halaman sendiri, {$snapshot->competitors_count} kompetitor).",
        ];
    }

    /**
     * Persist a verified SERP snapshot (either from authorized SERP provider OR explicit manual snapshot import).
     *
     * @param  list<array{position: int, url: string, title?: ?string, snippet?: ?string, result_type?: string}>  $results
     */
    public function persistSnapshotResults(
        KeywordInventoryItem $item,
        string $providerKey,
        array $results,
        string $country = 'ID',
        string $language = 'id',
        string $device = 'desktop',
        int $resultsLimit = 20,
        ?string $location = null,
    ): KeywordSerpSnapshot {
        $item->loadMissing('website', 'competitors');
        $website = $item->website;

        $trackedDomains = $item->competitors
            ->pluck('competitor_domain')
            ->map(static fn ($d) => strtolower(trim((string) $d)))
            ->filter()
            ->values()
            ->all();

        $ignoredDomains = KeywordSerpResult::query()
            ->where('keyword_inventory_item_id', $item->id)
            ->where('is_ignored', true)
            ->pluck('domain')
            ->map(static fn ($d) => strtolower(trim((string) $d)))
            ->unique()
            ->values()
            ->all();

        return DB::transaction(function () use (
            $item,
            $website,
            $providerKey,
            $results,
            $country,
            $language,
            $device,
            $resultsLimit,
            $location,
            $trackedDomains,
            $ignoredDomains
        ): KeywordSerpSnapshot {
            $snapshot = KeywordSerpSnapshot::query()->create([
                'company_id' => $item->company_id ?? $website?->company_id,
                'website_id' => $item->website_id,
                'keyword_inventory_item_id' => $item->id,
                'provider' => $providerKey,
                'search_engine' => 'google',
                'country' => strtoupper($country),
                'language' => strtolower($language),
                'location' => $location,
                'device' => $device,
                'results_limit' => $resultsLimit,
                'status' => 'completed',
                'checked_at' => now(),
            ]);

            $bestOwnPos = null;
            $ownPagesCount = 0;
            $competitorDomains = [];

            $articlesByHash = Article::query()
                ->where('website_id', $item->website_id)
                ->get(['id', 'title', 'normalized_url', 'focus_keyword'])
                ->keyBy(static fn (Article $a): string => KeywordPageAppearance::hashUrl((string) $a->normalized_url));

            foreach ($results as $row) {
                $url = trim((string) ($row['url'] ?? ''));
                if ($url === '') {
                    continue;
                }

                $pos = max(1, (int) ($row['position'] ?? 1));
                $classified = $this->classifier->classify($website, $url, $trackedDomains, $ignoredDomains);

                KeywordSerpResult::query()->create([
                    'snapshot_id' => $snapshot->id,
                    'keyword_inventory_item_id' => $item->id,
                    'website_id' => $item->website_id,
                    'organic_position' => $pos,
                    'result_url' => $url,
                    'domain' => $classified['domain'],
                    'page_title' => filled($row['title'] ?? null) ? mb_substr(trim((string) $row['title']), 0, 500) : null,
                    'snippet' => filled($row['snippet'] ?? null) ? trim((string) $row['snippet']) : null,
                    'result_type' => (string) ($row['result_type'] ?? 'organic'),
                    'category' => $classified['category'],
                    'page_type' => $classified['page_type'],
                    'is_tracked_competitor' => $classified['is_tracked'],
                    'is_ignored' => $classified['is_ignored'],
                ]);

                if ($classified['category'] === 'own_website') {
                    $ownPagesCount++;
                    if ($bestOwnPos === null || $pos < $bestOwnPos) {
                        $bestOwnPos = $pos;
                    }

                    // Upsert EVERY own-website URL appearing in SERP into keyword_page_appearances (no Yoast Focus Keyphrase required!)
                    $urlHash = KeywordPageAppearance::hashUrl($url);
                    $article = $articlesByHash->get($urlHash);
                    $focusKw = $article?->focus_keyword;
                    $matchesFocus = filled($focusKw)
                        && mb_strtolower(trim((string) $focusKw), 'UTF-8') === mb_strtolower(trim($item->keyword), 'UTF-8');

                    $existingAppearance = KeywordPageAppearance::query()
                        ->where('keyword_inventory_item_id', $item->id)
                        ->where('normalized_url_hash', $urlHash)
                        ->first();

                    $newSource = $existingAppearance && in_array($existingAppearance->source, ['gsc', 'both'], true) ? 'both' : 'serp';

                    KeywordPageAppearance::query()->updateOrCreate(
                        [
                            'keyword_inventory_item_id' => $item->id,
                            'normalized_url_hash' => $urlHash,
                        ],
                        [
                            'company_id' => $item->company_id ?? $website?->company_id,
                            'website_id' => $item->website_id,
                            'article_id' => $article?->id ?? $existingAppearance?->article_id,
                            'url' => $url,
                            'page_title' => filled($row['title'] ?? null) ? trim((string) $row['title']) : ($article?->title ?? $existingAppearance?->page_title),
                            'page_type' => $classified['page_type'],
                            'source' => $newSource,
                            'serp_position' => $pos,
                            'has_matching_focus_keyword' => $matchesFocus,
                            'focus_keyword' => $focusKw,
                            'last_seen_at' => now(),
                        ]
                    );
                } elseif ($classified['category'] === 'competitor') {
                    $competitorDomains[$classified['domain']] = true;
                }
            }

            $competitorsCount = count($competitorDomains);

            $snapshot->update([
                'best_own_position' => $bestOwnPos,
                'own_pages_count' => $ownPagesCount,
                'competitors_count' => $competitorsCount,
            ]);

            $totalOwnPages = KeywordPageAppearance::query()
                ->where('keyword_inventory_item_id', $item->id)
                ->count();

            $item->update([
                'best_own_position' => $bestOwnPos,
                'own_pages_count' => $totalOwnPages,
                'competitors_count' => $competitorsCount,
                'last_serp_checked_at' => now(),
            ]);

            return $snapshot->fresh('results');
        });
    }
}
