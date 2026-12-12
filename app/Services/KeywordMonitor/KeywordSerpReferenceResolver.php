<?php

namespace App\Services\KeywordMonitor;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\ManagedKeyword;
use App\Models\ManualSerpResultUrl;
use App\Models\SerpRankSnapshot;
use App\Services\Serp\SerpRankFormatter;
use Illuminate\Support\Collection;

class KeywordSerpReferenceResolver
{
    public const DEFAULT_COUNTRY_CODE = 'ID';

    public const DEFAULT_LOCATION_NAME = 'Indonesia (Nationwide)';

    public const DEFAULT_LANGUAGE_CODE = 'id';

    public const DEFAULT_LANGUAGE_LABEL = 'Indonesian (id)';

    public const STALE_AFTER_DAYS = 7;

    /**
     * Resolve verified manual SERP observation references for a batch of GSC keyword hashes.
     * Strictly filters by device, country, language, and manual observation source_type.
     * Never borrows Mobile snapshots for Desktop (or vice versa), never uses failed snapshots
     * as ranking, and never falls back to GSC Average Position.
     *
     * @param  list<string>  $queryHashes
     * @return array<string, array<string, mixed>>
     */
    public function resolveForHashes(
        array $queryHashes,
        SerpDevice $device = SerpDevice::Desktop,
        string $countryCode = self::DEFAULT_COUNTRY_CODE,
        string $languageCode = self::DEFAULT_LANGUAGE_CODE,
    ): array {
        $uniqueHashes = array_values(array_unique(array_filter($queryHashes, static fn (string $h): bool => $h !== '')));
        if ($uniqueHashes === []) {
            return [];
        }

        $country = strtoupper(trim($countryCode));
        $language = strtolower(trim($languageCode));

        $managedByHash = ManagedKeyword::query()
            ->whereIn('keyword_hash', $uniqueHashes)
            ->where('country_code', $country)
            ->where('language_code', $language)
            ->get()
            ->keyBy('keyword_hash');

        $managedIds = $managedByHash->pluck('id')->all();

        /** @var Collection<int, Collection<int, SerpRankSnapshot>> $snapshotsByManagedId */
        $snapshotsByManagedId = $managedIds !== []
            ? SerpRankSnapshot::query()
                ->with([
                    'bestArticle:id,title,url,normalized_url',
                    'resultUrls.article:id,title,url,normalized_url',
                ])
                ->whereIn('managed_keyword_id', $managedIds)
                ->where('device', $device->value)
                ->where('country_code', $country)
                ->where('language_code', $language)
                ->where('source_type', SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION)
                ->orderByDesc('checked_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy('managed_keyword_id')
            : collect();

        $results = [];
        foreach ($uniqueHashes as $hash) {
            /** @var ?ManagedKeyword $managed */
            $managed = $managedByHash->get($hash);

            if ($managed === null) {
                $results[$hash] = $this->untrackedPayload($device, $country, $language);

                continue;
            }

            /** @var Collection<int, SerpRankSnapshot> $snaps */
            $snaps = $snapshotsByManagedId->get($managed->id, collect());
            $results[$hash] = $this->resolveFromSnapshots($managed, $snaps, $device, $country, $language);
        }

        return $results;
    }

    /**
     * Resolve a single keyword hash (e.g. for Keyword Detail view).
     *
     * @return array<string, mixed>
     */
    public function resolveSingle(
        string $queryHash,
        SerpDevice $device = SerpDevice::Desktop,
        string $countryCode = self::DEFAULT_COUNTRY_CODE,
        string $languageCode = self::DEFAULT_LANGUAGE_CODE,
    ): array {
        $resolved = $this->resolveForHashes([$queryHash], $device, $countryCode, $languageCode);

        return $resolved[$queryHash] ?? $this->untrackedPayload($device, strtoupper(trim($countryCode)), strtolower(trim($languageCode)));
    }

    /**
     * @param  Collection<int, SerpRankSnapshot>  $snaps
     * @return array<string, mixed>
     */
    private function resolveFromSnapshots(
        ManagedKeyword $managed,
        Collection $snaps,
        SerpDevice $device,
        string $country,
        string $language,
    ): array {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        $base = [
            'is_tracked' => true,
            'managed_keyword_id' => $managed->id,
            'managed_keyword_active' => (bool) $managed->is_active,
            'device' => $device->value,
            'device_label' => $device->label(),
            'country_code' => $country,
            'location_name' => $managed->location_name ?: self::DEFAULT_LOCATION_NAME,
            'language_code' => $language,
            'language_label' => $language === 'id' ? self::DEFAULT_LANGUAGE_LABEL : $language,
        ];

        if ($snaps->isEmpty()) {
            return array_merge($base, [
                'status' => 'unchecked',
                'status_label' => 'Belum Diperiksa',
                'rank' => null,
                'rank_display' => 'Belum Diperiksa',
                'page_number' => null,
                'page_bucket' => 'unchecked',
                'page_label' => '—',
                'page_short' => '—',
                'badge_variant' => 'neutral',
                'is_stale' => false,
                'stale_label' => null,
                'latest_attempt_failed' => false,
                'checked_at' => null,
                'checked_at_display' => null,
                'checked_at_date' => null,
                'error_message' => null,
                'best_article' => null,
                'serp_articles' => [],
                'serp_articles_count' => 0,
                'snapshot_id' => null,
            ]);
        }

        /** @var SerpRankSnapshot $latestAttempt */
        $latestAttempt = $snaps->first();

        /** @var ?SerpRankSnapshot $latestValid */
        $latestValid = $snaps->first(
            static fn (SerpRankSnapshot $s): bool => in_array($s->status, [
                SerpCheckStatus::Found,
                SerpCheckStatus::NotFoundWithinLimit,
            ], true)
        );

        if ($latestValid === null) {
            if ($latestAttempt->status === SerpCheckStatus::Failed) {
                return array_merge($base, [
                    'status' => 'failed',
                    'status_label' => 'Gagal Diperiksa',
                    'rank' => null,
                    'rank_display' => 'Gagal Diperiksa',
                    'page_number' => null,
                    'page_bucket' => 'failed',
                    'page_label' => '—',
                    'page_short' => '—',
                    'badge_variant' => 'fail',
                    'is_stale' => false,
                    'stale_label' => null,
                    'latest_attempt_failed' => true,
                    'checked_at' => $latestAttempt->checked_at,
                    'checked_at_display' => $latestAttempt->checked_at?->timezone($tz)->format('d M Y H:i'),
                    'checked_at_date' => $latestAttempt->checked_at?->timezone($tz)->toDateString(),
                    'error_message' => $latestAttempt->error_message,
                    'best_article' => null,
                    'serp_articles' => [],
                    'serp_articles_count' => 0,
                    'snapshot_id' => $latestAttempt->id,
                ]);
            }

            return array_merge($base, [
                'status' => 'incomplete_check',
                'status_label' => 'Belum Diperiksa Lengkap',
                'rank' => null,
                'rank_display' => 'Belum Diperiksa Lengkap',
                'page_number' => null,
                'page_bucket' => 'incomplete_check',
                'page_label' => '—',
                'page_short' => '—',
                'badge_variant' => 'warning',
                'is_stale' => false,
                'stale_label' => null,
                'latest_attempt_failed' => false,
                'checked_at' => $latestAttempt->checked_at,
                'checked_at_display' => $latestAttempt->checked_at?->timezone($tz)->format('d M Y H:i'),
                'checked_at_date' => $latestAttempt->checked_at?->timezone($tz)->toDateString(),
                'error_message' => null,
                'best_article' => null,
                'serp_articles' => [],
                'serp_articles_count' => 0,
                'snapshot_id' => $latestAttempt->id,
            ]);
        }

        $isStale = $latestValid->checked_at !== null
            && $latestValid->checked_at->lt(now()->subDays(self::STALE_AFTER_DAYS));

        $latestAttemptFailed = $latestAttempt->id !== $latestValid->id
            && $latestAttempt->status === SerpCheckStatus::Failed;

        if ($latestValid->status === SerpCheckStatus::NotFoundWithinLimit || $latestValid->domain_rank === null) {
            return array_merge($base, [
                'status' => 'not_found_within_limit',
                'status_label' => '30+',
                'rank' => null,
                'rank_display' => '30+',
                'page_number' => null,
                'page_bucket' => 'page_30_plus',
                'page_label' => '3+ / Di luar 3 halaman pertama',
                'page_short' => '3+',
                'badge_variant' => 'neutral',
                'is_stale' => $isStale,
                'stale_label' => $isStale ? 'Perlu Diperiksa Ulang' : null,
                'latest_attempt_failed' => $latestAttemptFailed,
                'checked_at' => $latestValid->checked_at,
                'checked_at_display' => $latestValid->checked_at?->timezone($tz)->format('d M Y H:i'),
                'checked_at_date' => $latestValid->checked_at?->timezone($tz)->toDateString(),
                'error_message' => $latestAttemptFailed ? $latestAttempt->error_message : null,
                'best_article' => null,
                'serp_articles' => [],
                'serp_articles_count' => 0,
                'snapshot_id' => $latestValid->id,
            ]);
        }

        $rank = (int) $latestValid->domain_rank;
        $formatted = SerpRankFormatter::format($rank, SerpCheckStatus::Found, (int) $latestValid->search_depth);

        // Extract ALL articles strictly from this SINGLE observation session (never merge sessions or copy best rank).
        $serpArticles = [];
        $bestPosition = null;

        $orderedResultUrls = $latestValid->resultUrls->sortBy('position')->values();
        if ($orderedResultUrls->isNotEmpty()) {
            $bestPosition = (int) $orderedResultUrls->first()->position;
            foreach ($orderedResultUrls as $entry) {
                /** @var ManualSerpResultUrl $entry */
                $pos = (int) $entry->position;
                $entryFmt = SerpRankFormatter::format($pos, SerpCheckStatus::Found, (int) $latestValid->search_depth);
                $title = $entry->article?->title ?: (filled($entry->title) ? (string) $entry->title : null);

                $serpArticles[] = [
                    'position' => $pos,
                    'rank_display' => $entryFmt['rank_display'],
                    'page_number' => $entryFmt['page_number'],
                    'page_label' => $entryFmt['page_label'],
                    'badge_variant' => $entryFmt['badge_variant'],
                    'url' => (string) $entry->url,
                    'article_id' => $entry->article_id,
                    'article_title' => $title,
                    'is_best' => $pos === $bestPosition,
                    'is_target' => (bool) $entry->is_target_url,
                ];
            }
        } elseif (filled($latestValid->best_url)) {
            $title = $latestValid->bestArticle?->title ?: (filled($latestValid->best_title) ? (string) $latestValid->best_title : null);
            $serpArticles[] = [
                'position' => $rank,
                'rank_display' => $formatted['rank_display'],
                'page_number' => $formatted['page_number'],
                'page_label' => $formatted['page_label'],
                'badge_variant' => $formatted['badge_variant'],
                'url' => (string) $latestValid->best_url,
                'article_id' => $latestValid->best_article_id,
                'article_title' => $title,
                'is_best' => true,
                'is_target' => (bool) $latestValid->target_url_found && $latestValid->target_url_rank === $rank,
            ];
        }

        $bestArticle = $serpArticles[0] ?? null;
        $effectiveRank = $bestArticle !== null ? (int) $bestArticle['position'] : $rank;
        $effectiveFormatted = SerpRankFormatter::format($effectiveRank, SerpCheckStatus::Found, (int) $latestValid->search_depth);

        return array_merge($base, [
            'status' => 'found',
            'status_label' => $effectiveFormatted['rank_display'],
            'rank' => $effectiveFormatted['rank'],
            'rank_display' => $effectiveFormatted['rank_display'],
            'page_number' => $effectiveFormatted['page_number'],
            'page_bucket' => $effectiveFormatted['page_bucket'],
            'page_label' => $effectiveFormatted['page_label'],
            'page_short' => $effectiveFormatted['page_short'],
            'badge_variant' => $effectiveFormatted['badge_variant'],
            'is_stale' => $isStale,
            'stale_label' => $isStale ? 'Perlu Diperiksa Ulang' : null,
            'latest_attempt_failed' => $latestAttemptFailed,
            'checked_at' => $latestValid->checked_at,
            'checked_at_display' => $latestValid->checked_at?->timezone($tz)->format('d M Y H:i'),
            'checked_at_date' => $latestValid->checked_at?->timezone($tz)->toDateString(),
            'error_message' => $latestAttemptFailed ? $latestAttempt->error_message : null,
            'best_article' => $bestArticle,
            'serp_articles' => $serpArticles,
            'serp_articles_count' => count($serpArticles),
            'snapshot_id' => $latestValid->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function untrackedPayload(SerpDevice $device, string $country, string $language): array
    {
        return [
            'is_tracked' => false,
            'managed_keyword_id' => null,
            'managed_keyword_active' => false,
            'device' => $device->value,
            'device_label' => $device->label(),
            'country_code' => $country,
            'location_name' => self::DEFAULT_LOCATION_NAME,
            'language_code' => $language,
            'language_label' => $language === 'id' ? self::DEFAULT_LANGUAGE_LABEL : $language,
            'status' => 'untracked',
            'status_label' => 'Belum Dilacak',
            'rank' => null,
            'rank_display' => 'Belum Dilacak',
            'page_number' => null,
            'page_bucket' => 'untracked',
            'page_label' => '—',
            'page_short' => '—',
            'badge_variant' => 'neutral',
            'is_stale' => false,
            'stale_label' => null,
            'latest_attempt_failed' => false,
            'checked_at' => null,
            'checked_at_display' => null,
            'checked_at_date' => null,
            'error_message' => null,
            'best_article' => null,
            'serp_articles' => [],
            'serp_articles_count' => 0,
            'snapshot_id' => null,
        ];
    }
}
