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

    /**
     * Compare latest SERP snapshot against the previous snapshot strictly within the SAME
     * search context (country, language, device, location). Never compares mismatched contexts
     * and never outputs position 0.
     *
     * @return array{
     *     status: string,
     *     context_label: string,
     *     current_position: ?int,
     *     previous_position: ?int,
     *     delta: ?int,
     *     movement_label: string,
     *     movement_variant: string,
     *     current_checked_at: ?string,
     *     previous_checked_at: ?string,
     *     results_limit: int
     * }
     */
    public function compareWeeklyMovement(
        KeywordInventoryItem $item,
        string $country = 'ID',
        string $language = 'id',
        string $device = 'desktop',
        ?string $location = null,
    ): array {
        $normalizedCountry = strtoupper(trim($country));
        $normalizedLanguage = strtolower(trim($language));
        $normalizedDevice = strtolower(trim($device));
        $normalizedLocation = filled($location) ? trim((string) $location) : null;

        $contextLabel = $normalizedCountry.' / '.strtoupper($normalizedLanguage).' · '.ucfirst($normalizedDevice)
            .($normalizedLocation !== null ? ' · '.$normalizedLocation : '');

        $snapshots = KeywordSerpSnapshot::query()
            ->where('keyword_inventory_item_id', $item->id)
            ->where('status', 'completed')
            ->where('country', $normalizedCountry)
            ->where('language', $normalizedLanguage)
            ->where('device', $normalizedDevice)
            ->when(
                $normalizedLocation === null,
                fn ($q) => $q->whereNull('location'),
                fn ($q) => $q->where('location', $normalizedLocation)
            )
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $current = $snapshots->first();
        if ($current === null) {
            return [
                'status' => 'no_snapshot',
                'context_label' => $contextLabel,
                'current_position' => null,
                'previous_position' => null,
                'delta' => null,
                'movement_label' => 'Belum ada snapshot',
                'movement_variant' => 'neutral',
                'current_checked_at' => null,
                'previous_checked_at' => null,
                'results_limit' => $this->config->defaultResultsLimit(),
            ];
        }

        $limit = max(10, (int) ($current->results_limit ?: 20));
        $currentPos = ($current->best_own_position !== null && (int) $current->best_own_position > 0)
            ? (int) $current->best_own_position
            : null;

        // Prefer a comparable snapshot from at least 5 days earlier (weekly baseline), else immediate previous comparable snapshot
        $targetCutoff = $current->checked_at?->copy()->subDays(5);
        $previous = $snapshots->slice(1)->first(
            static fn (KeywordSerpSnapshot $snap): bool => $targetCutoff !== null
                && $snap->checked_at !== null
                && $snap->checked_at->lessThanOrEqualTo($targetCutoff)
        ) ?? $snapshots->get(1);

        if ($previous === null) {
            return [
                'status' => 'insufficient_history',
                'context_label' => $contextLabel,
                'current_position' => $currentPos,
                'previous_position' => null,
                'delta' => null,
                'movement_label' => $currentPos !== null ? 'Baseline (#'.$currentPos.')' : 'Not Found in Top '.$limit,
                'movement_variant' => $currentPos !== null ? 'info' : 'neutral',
                'current_checked_at' => $current->checked_at?->toIso8601String(),
                'previous_checked_at' => null,
                'results_limit' => $limit,
            ];
        }

        $previousPos = ($previous->best_own_position !== null && (int) $previous->best_own_position > 0)
            ? (int) $previous->best_own_position
            : null;

        if ($previousPos !== null && $currentPos !== null) {
            $delta = $previousPos - $currentPos;
            if ($delta > 0) {
                $label = "Naik {$delta} posisi";
                $variant = 'pass';
            } elseif ($delta < 0) {
                $label = 'Turun '.abs($delta).' posisi';
                $variant = 'fail';
            } else {
                $label = 'Tetap';
                $variant = 'neutral';
            }

            return [
                'status' => 'compared',
                'context_label' => $contextLabel,
                'current_position' => $currentPos,
                'previous_position' => $previousPos,
                'delta' => $delta,
                'movement_label' => $label,
                'movement_variant' => $variant,
                'current_checked_at' => $current->checked_at?->toIso8601String(),
                'previous_checked_at' => $previous->checked_at?->toIso8601String(),
                'results_limit' => $limit,
            ];
        }

        if ($previousPos === null && $currentPos !== null) {
            return [
                'status' => 'entered_top',
                'context_label' => $contextLabel,
                'current_position' => $currentPos,
                'previous_position' => null,
                'delta' => null,
                'movement_label' => "Masuk Top {$limit} (#{$currentPos})",
                'movement_variant' => 'pass',
                'current_checked_at' => $current->checked_at?->toIso8601String(),
                'previous_checked_at' => $previous->checked_at?->toIso8601String(),
                'results_limit' => $limit,
            ];
        }

        if ($previousPos !== null && $currentPos === null) {
            return [
                'status' => 'dropped_out',
                'context_label' => $contextLabel,
                'current_position' => null,
                'previous_position' => $previousPos,
                'delta' => null,
                'movement_label' => "Keluar dari Top {$limit}",
                'movement_variant' => 'fail',
                'current_checked_at' => $current->checked_at?->toIso8601String(),
                'previous_checked_at' => $previous->checked_at?->toIso8601String(),
                'results_limit' => $limit,
            ];
        }

        return [
            'status' => 'not_found',
            'context_label' => $contextLabel,
            'current_position' => null,
            'previous_position' => null,
            'delta' => null,
            'movement_label' => "Not Found in Top {$limit}",
            'movement_variant' => 'neutral',
            'current_checked_at' => $current->checked_at?->toIso8601String(),
            'previous_checked_at' => $previous->checked_at?->toIso8601String(),
            'results_limit' => $limit,
        ];
    }

    /**
     * Lightweight verified provider connectivity test for Master Admin.
     *
     * @return array{ok: bool, provider: string, results_count: int, message: string}
     */
    public function testActiveProviderConnection(): array
    {
        $provider = $this->providerManager->activeProvider();
        if (! $provider->isConfigured()) {
            return [
                'ok' => false,
                'provider' => $provider->providerKey(),
                'results_count' => 0,
                'message' => 'SERP provider belum diaktifkan atau API key belum tersimpan.',
            ];
        }

        if (! $this->config->hasRemainingQuota()) {
            return [
                'ok' => false,
                'provider' => $provider->providerKey(),
                'results_count' => 0,
                'message' => 'Kuota bulanan SERP API sudah habis. Naikkan batas kuota untuk menguji koneksi.',
            ];
        }

        $response = $provider->search(
            keyword: 'seo audit checklist',
            country: 'ID',
            language: 'id',
            device: 'desktop',
            limit: 10,
        );

        if ($response['ok']) {
            $this->config->recordUsage(1);

            return [
                'ok' => true,
                'provider' => $response['provider'],
                'results_count' => count($response['results']),
                'message' => 'Koneksi SERP provider berhasil diverifikasi ('.count($response['results']).' hasil organik diterima).',
            ];
        }

        return [
            'ok' => false,
            'provider' => $response['provider'],
            'results_count' => 0,
            'message' => $response['message'],
        ];
    }
}
