<?php

namespace App\Services\Ranking;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\Article;
use App\Models\GscPerformanceRow;
use App\Models\KeywordTrackingConfiguration;
use App\Models\ManagedKeyword;
use App\Models\SerpRankSnapshot;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Articles\UrlNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RankingMonitorService
{
    public const DEFAULT_COUNTRY_CODE = 'ID';

    public const DEFAULT_LOCATION_NAME = 'Indonesia (Nationwide)';

    public const DEFAULT_LANGUAGE_CODE = 'id';

    public const DEFAULT_SEARCH_DEPTH = 30;

    public function __construct(
        private readonly RankingProviderInterface $provider,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function provider(): RankingProviderInterface
    {
        return $this->provider;
    }

    /**
     * Create a manually managed keyword with strictly separate Desktop and Mobile tracking configs.
     *
     * @param  array{keyword: string, article_id?: ?int, target_url?: ?string, notes?: ?string}  $data
     */
    public function createKeyword(array $data, User $actor, ?string $ipAddress = null): ManagedKeyword
    {
        $normalizedKeyword = $this->normalizeKeyword($data['keyword']);
        $keywordHash = ManagedKeyword::hashKeyword($normalizedKeyword);
        $uniquenessKey = ManagedKeyword::buildActiveUniquenessKey(
            $keywordHash,
            self::DEFAULT_COUNTRY_CODE,
            self::DEFAULT_LANGUAGE_CODE
        );

        $exists = ManagedKeyword::query()
            ->where('active_uniqueness_key', $uniquenessKey)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'keyword' => 'Keyword ini sudah terdaftar pada daftar pantauan Ranking Monitor (Indonesia).',
            ]);
        }

        [$articleId, $targetUrl, $targetUrlHash] = $this->resolveArticleAndTargetUrl(
            isset($data['article_id']) ? (int) $data['article_id'] : null,
            isset($data['target_url']) ? (string) $data['target_url'] : null
        );

        $managedKeyword = DB::transaction(function () use (
            $normalizedKeyword,
            $keywordHash,
            $uniquenessKey,
            $articleId,
            $targetUrl,
            $targetUrlHash,
            $data,
            $actor
        ): ManagedKeyword {
            $keyword = ManagedKeyword::query()->create([
                'keyword' => $normalizedKeyword,
                'keyword_hash' => $keywordHash,
                'active_uniqueness_key' => $uniquenessKey,
                'article_id' => $articleId,
                'target_url' => $targetUrl,
                'target_url_hash' => $targetUrlHash,
                'country_code' => self::DEFAULT_COUNTRY_CODE,
                'location_name' => self::DEFAULT_LOCATION_NAME,
                'language_code' => self::DEFAULT_LANGUAGE_CODE,
                'search_depth' => self::DEFAULT_SEARCH_DEPTH,
                'is_active' => true,
                'notes' => isset($data['notes']) && filled($data['notes']) ? trim((string) $data['notes']) : null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            foreach (SerpDevice::all() as $device) {
                KeywordTrackingConfiguration::query()->create([
                    'managed_keyword_id' => $keyword->id,
                    'search_engine' => 'google',
                    'country_code' => self::DEFAULT_COUNTRY_CODE,
                    'location_name' => self::DEFAULT_LOCATION_NAME,
                    'language_code' => self::DEFAULT_LANGUAGE_CODE,
                    'device' => $device->value,
                    'search_depth' => self::DEFAULT_SEARCH_DEPTH,
                    'is_active' => true,
                ]);
            }

            return $keyword;
        });

        $this->activityLogger->log(
            action: 'ranking_beta.keyword_created',
            actor: $actor,
            subject: $managedKeyword,
            metadata: [
                'keyword' => $managedKeyword->keyword,
                'article_id' => $managedKeyword->article_id,
            ],
            ipAddress: $ipAddress
        );

        return $managedKeyword->load(['article', 'trackingConfigurations']);
    }

    /**
     * @param  array{keyword: string, article_id?: ?int, target_url?: ?string, notes?: ?string}  $data
     */
    public function updateKeyword(ManagedKeyword $managedKeyword, array $data, User $actor, ?string $ipAddress = null): ManagedKeyword
    {
        $normalizedKeyword = $this->normalizeKeyword($data['keyword']);
        $keywordHash = ManagedKeyword::hashKeyword($normalizedKeyword);
        $uniquenessKey = ManagedKeyword::buildActiveUniquenessKey(
            $keywordHash,
            $managedKeyword->country_code ?: self::DEFAULT_COUNTRY_CODE,
            $managedKeyword->language_code ?: self::DEFAULT_LANGUAGE_CODE
        );

        $duplicate = ManagedKeyword::query()
            ->where('active_uniqueness_key', $uniquenessKey)
            ->whereKeyNot($managedKeyword->id)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'keyword' => 'Keyword lain dengan frasa yang sama sudah ada pada daftar pantauan.',
            ]);
        }

        [$articleId, $targetUrl, $targetUrlHash] = $this->resolveArticleAndTargetUrl(
            isset($data['article_id']) && filled($data['article_id']) ? (int) $data['article_id'] : null,
            isset($data['target_url']) ? (string) $data['target_url'] : null
        );

        $managedKeyword->update([
            'keyword' => $normalizedKeyword,
            'keyword_hash' => $keywordHash,
            'active_uniqueness_key' => $uniquenessKey,
            'article_id' => $articleId,
            'target_url' => $targetUrl,
            'target_url_hash' => $targetUrlHash,
            'notes' => isset($data['notes']) && filled($data['notes']) ? trim((string) $data['notes']) : null,
            'updated_by' => $actor->id,
        ]);

        $this->activityLogger->log(
            action: 'ranking_beta.keyword_updated',
            actor: $actor,
            subject: $managedKeyword,
            metadata: [
                'keyword' => $managedKeyword->keyword,
                'article_id' => $managedKeyword->article_id,
            ],
            ipAddress: $ipAddress
        );

        return $managedKeyword->fresh(['article', 'trackingConfigurations']);
    }

    /**
     * Soft-delete keyword while preserving all historical SERP snapshots safely.
     */
    public function deleteKeyword(ManagedKeyword $managedKeyword, User $actor, ?string $ipAddress = null): void
    {
        DB::transaction(function () use ($managedKeyword, $actor): void {
            $managedKeyword->update([
                'is_active' => false,
                'active_uniqueness_key' => null,
                'updated_by' => $actor->id,
            ]);
            $managedKeyword->delete();
        });

        $this->activityLogger->log(
            action: 'ranking_beta.keyword_deleted',
            actor: $actor,
            subject: $managedKeyword,
            metadata: ['keyword' => $managedKeyword->keyword],
            ipAddress: $ipAddress
        );
    }

    /**
     * Run a provider-backed ranking check for a single device (Desktop OR Mobile — strictly separated).
     * Never mixes Desktop and Mobile, never fabricates ranks, never marks failed checks as 30+.
     */
    public function runCheck(ManagedKeyword $managedKeyword, SerpDevice $device, User $actor, ?string $ipAddress = null): SerpRankSnapshot
    {
        $config = $managedKeyword->trackingConfigurations()
            ->firstOrCreate(
                ['device' => $device->value],
                [
                    'search_engine' => 'google',
                    'country_code' => $managedKeyword->country_code ?: self::DEFAULT_COUNTRY_CODE,
                    'location_name' => $managedKeyword->location_name ?: self::DEFAULT_LOCATION_NAME,
                    'language_code' => $managedKeyword->language_code ?: self::DEFAULT_LANGUAGE_CODE,
                    'search_depth' => $managedKeyword->search_depth ?: self::DEFAULT_SEARCH_DEPTH,
                    'is_active' => true,
                ]
            );

        $result = $this->provider->checkKeyword($managedKeyword, $device);
        $checkedAt = now();

        $matchedArticleId = null;
        if ($result->foundUrl !== null) {
            try {
                $normalizedFound = $this->urlNormalizer->normalize($result->foundUrl);
                $matchedArticleId = Article::publishedPosts()
                    ->where('normalized_url_hash', Article::hashNormalizedUrl($normalizedFound))
                    ->value('id');
            } catch (\InvalidArgumentException) {
                $matchedArticleId = null;
            }
        }

        $domainRank = ($result->status === SerpCheckStatus::Found && $result->organicRank !== null && $result->organicRank >= 1 && $result->organicRank <= 30)
            ? $result->organicRank
            : null;

        $snapshot = DB::transaction(function () use (
            $managedKeyword,
            $config,
            $device,
            $result,
            $checkedAt,
            $domainRank,
            $matchedArticleId,
            $actor
        ): SerpRankSnapshot {
            $snapshot = SerpRankSnapshot::query()->create([
                'managed_keyword_id' => $managedKeyword->id,
                'tracking_configuration_id' => $config->id,
                'recorded_by' => $actor->id,
                'snapshot_key' => sprintf('beta-%d-%s-%s', $managedKeyword->id, $device->value, Str::uuid()->toString()),
                'provider' => $result->provider,
                'source_type' => $result->provider === 'unconfigured' ? 'provider_unconfigured' : 'serp_api',
                'country_code' => $config->country_code,
                'location_name' => $config->location_name,
                'language_code' => $config->language_code,
                'device' => $device->value,
                'search_depth' => $config->search_depth,
                'checked_at' => $checkedAt,
                'status' => $result->status->value,
                'domain_rank' => $domainRank,
                'best_article_id' => $matchedArticleId,
                'best_url' => $result->foundUrl,
                'best_title' => $result->foundTitle,
                'target_url' => $managedKeyword->target_url,
                'target_url_found' => $result->foundUrl !== null && $managedKeyword->target_url !== null
                    && strcasecmp($result->foundUrl, $managedKeyword->target_url) === 0,
                'matched_urls' => $result->matchedUrls,
                'total_organic_results_checked' => $result->totalOrganicResultsChecked,
                'error_code' => $result->errorCode,
                'error_message' => $result->errorMessage,
            ]);

            $config->update([
                'last_checked_at' => $checkedAt,
                'last_status' => $result->status->value,
                'last_domain_rank' => $domainRank,
            ]);

            return $snapshot;
        });

        $this->activityLogger->log(
            action: 'ranking_beta.keyword_checked',
            actor: $actor,
            subject: $managedKeyword,
            metadata: [
                'device' => $device->value,
                'provider' => $result->provider,
                'status' => $result->status->value,
                'organic_rank' => $domainRank,
                'error_code' => $result->errorCode,
            ],
            ipAddress: $ipAddress
        );

        return $snapshot;
    }

    /**
     * Format organic SERP snapshot strictly (integer #1..#30, 30+ ONLY on NotFoundWithinLimit, never 30+ on error).
     *
     * @return array{
     *     state: string,
     *     rank_label: string,
     *     page_label: string,
     *     variant: string,
     *     checked_at_label: ?string,
     *     source_label: string,
     *     found_url: ?string,
     *     error_message: ?string
     * }
     */
    public function formatSnapshot(?SerpRankSnapshot $snapshot): array
    {
        if ($snapshot === null) {
            return [
                'state' => 'unchecked',
                'rank_label' => 'Belum Diperiksa',
                'page_label' => '—',
                'variant' => 'neutral',
                'checked_at_label' => null,
                'source_label' => 'Belum ada snapshot',
                'found_url' => null,
                'error_message' => null,
            ];
        }

        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $checkedAt = $snapshot->checked_at?->timezone($tz)->format('d M Y H:i');
        $sourceLabel = match ($snapshot->provider) {
            'unconfigured' => 'Provider belum dikonfigurasi',
            'manual_observation', 'manual' => 'Observasi Manual Historis',
            default => strtoupper((string) $snapshot->provider),
        };

        if ($snapshot->status === SerpCheckStatus::Failed) {
            return [
                'state' => 'failed',
                'rank_label' => 'Tidak Tersedia',
                'page_label' => '—',
                'variant' => 'fail',
                'checked_at_label' => $checkedAt,
                'source_label' => $sourceLabel,
                'found_url' => null,
                'error_message' => $snapshot->error_message ?: 'Pemeriksaan ranking gagal atau provider belum dikonfigurasi.',
            ];
        }

        if ($snapshot->status === SerpCheckStatus::IncompleteCheck) {
            return [
                'state' => 'incomplete',
                'rank_label' => 'Belum Lengkap',
                'page_label' => '—',
                'variant' => 'warning',
                'checked_at_label' => $checkedAt,
                'source_label' => $sourceLabel,
                'found_url' => $snapshot->best_url,
                'error_message' => $snapshot->error_message,
            ];
        }

        if ($snapshot->status === SerpCheckStatus::NotFoundWithinLimit) {
            return [
                'state' => 'not_found',
                'rank_label' => '30+',
                'page_label' => 'Di luar 30 hasil organik',
                'variant' => 'neutral',
                'checked_at_label' => $checkedAt,
                'source_label' => $sourceLabel,
                'found_url' => null,
                'error_message' => null,
            ];
        }

        $rank = $snapshot->domain_rank;
        if ($rank === null || $rank < 1 || $rank > 30) {
            return [
                'state' => 'unchecked',
                'rank_label' => 'Tidak Tersedia',
                'page_label' => '—',
                'variant' => 'neutral',
                'checked_at_label' => $checkedAt,
                'source_label' => $sourceLabel,
                'found_url' => $snapshot->best_url,
                'error_message' => null,
            ];
        }

        $pageLabel = match (true) {
            $rank <= 10 => 'Halaman 1',
            $rank <= 20 => 'Halaman 2',
            default => 'Halaman 3',
        };

        $variant = match (true) {
            $rank <= 10 => 'pass',
            $rank <= 20 => 'info',
            default => 'warning',
        };

        return [
            'state' => 'found',
            'rank_label' => '#'.$rank,
            'page_label' => $pageLabel,
            'variant' => $variant,
            'checked_at_label' => $checkedAt,
            'source_label' => $sourceLabel,
            'found_url' => $snapshot->best_url,
            'error_message' => null,
        ];
    }

    /**
     * Load latest GSC query-level Average Position references for a collection of keywords.
     * STRICTLY kept separate from Organic SERP Ranking (decimal Average Position ONLY, NEVER rounded to exact rank).
     *
     * @param  Collection<int, ManagedKeyword>  $keywords
     * @return array<string, array{avg_position: float, clicks: int, impressions: int, period_label: string}>
     */
    public function latestGscReferences(Collection $keywords): array
    {
        if ($keywords->isEmpty()) {
            return [];
        }

        $targetHashes = $keywords
            ->mapWithKeys(static fn (ManagedKeyword $kw): array => [
                mb_strtolower(trim($kw->keyword), 'UTF-8') => $kw->keyword_hash,
            ])
            ->all();

        $latestEndDate = GscPerformanceRow::query()
            ->whereJsonContains('dimension_schema', 'query')
            ->max('end_date');

        if (! filled($latestEndDate)) {
            return [];
        }

        $rows = GscPerformanceRow::query()
            ->where('end_date', $latestEndDate)
            ->orderByDesc('impressions')
            ->limit(2000)
            ->get(['dimension_schema', 'dimensions', 'clicks', 'impressions', 'position', 'start_date', 'end_date']);

        $references = [];

        foreach ($rows as $row) {
            $schema = is_array($row->dimension_schema) ? $row->dimension_schema : [];
            if ($schema !== ['query']) {
                continue;
            }

            $dimensions = is_array($row->dimensions) ? $row->dimensions : [];
            $query = trim((string) ($dimensions['query'] ?? $dimensions[0] ?? ''));
            $lower = mb_strtolower($query, 'UTF-8');

            if ($query === '' || ! isset($targetHashes[$lower]) || isset($references[$targetHashes[$lower]])) {
                continue;
            }

            $references[$targetHashes[$lower]] = [
                'avg_position' => (float) $row->position,
                'clicks' => (int) $row->clicks,
                'impressions' => (int) $row->impressions,
                'period_label' => sprintf(
                    '%s – %s',
                    $row->start_date?->format('d M') ?? '—',
                    $row->end_date?->format('d M Y') ?? '—'
                ),
            ];
        }

        return $references;
    }

    private function normalizeKeyword(string $keyword): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $keyword));
    }

    /**
     * @return array{0: ?int, 1: ?string, 2: ?string}
     */
    private function resolveArticleAndTargetUrl(?int $articleId, ?string $rawTargetUrl): array
    {
        $resolvedArticleId = null;
        $resolvedUrl = null;

        if ($articleId !== null && $articleId > 0) {
            $article = Article::publishedPosts()->find($articleId);
            if ($article !== null) {
                $resolvedArticleId = $article->id;
                $resolvedUrl = $article->normalized_url;
            }
        }

        $trimmedUrl = trim((string) $rawTargetUrl);
        if ($trimmedUrl !== '') {
            try {
                $resolvedUrl = $this->urlNormalizer->normalize($trimmedUrl);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages([
                    'target_url' => $e->getMessage(),
                ]);
            }
        }

        return [
            $resolvedArticleId,
            $resolvedUrl,
            $resolvedUrl !== null ? Article::hashNormalizedUrl($resolvedUrl) : null,
        ];
    }
}
