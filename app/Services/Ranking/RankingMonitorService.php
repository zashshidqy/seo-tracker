<?php

namespace App\Services\Ranking;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\Article;
use App\Models\Audit;
use App\Models\GscPerformanceRow;
use App\Models\KeywordTrackingConfiguration;
use App\Models\ManagedKeyword;
use App\Models\SerpRankSnapshot;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Articles\UrlNormalizer;
use Carbon\CarbonImmutable;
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
        private readonly SerpUrlMatcher $urlMatcher,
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
            isset($data['article_id']) && filled($data['article_id']) ? (int) $data['article_id'] : null,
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
     * Find an existing managed keyword for this article/phrase or create it cleanly without duplication.
     */
    public function findOrCreateKeywordForArticle(
        Article $article,
        string $rawKeyword,
        User $actor,
        ?string $ipAddress = null,
    ): ManagedKeyword {
        $normalizedKeyword = $this->normalizeKeyword($rawKeyword);
        $keywordHash = ManagedKeyword::hashKeyword($normalizedKeyword);
        $uniquenessKey = ManagedKeyword::buildActiveUniquenessKey(
            $keywordHash,
            self::DEFAULT_COUNTRY_CODE,
            self::DEFAULT_LANGUAGE_CODE
        );

        $existing = ManagedKeyword::query()
            ->where('active_uniqueness_key', $uniquenessKey)
            ->first();

        if ($existing !== null) {
            if ($existing->article_id === null) {
                $existing->update([
                    'article_id' => $article->id,
                    'target_url' => $article->normalized_url,
                    'target_url_hash' => Article::hashNormalizedUrl($article->normalized_url),
                    'updated_by' => $actor->id,
                ]);
            }

            return $existing->fresh(['article', 'trackingConfigurations']);
        }

        return $this->createKeyword([
            'keyword' => $normalizedKeyword,
            'article_id' => $article->id,
            'target_url' => $article->normalized_url,
        ], $actor, $ipAddress);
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
     * Evaluates organic results via SerpUrlMatcher so ONLY the exact target article URL matches target_url_rank.
     * NEVER mixes Desktop and Mobile, NEVER fabricates ranks, NEVER marks failed checks as not-found.
     */
    public function runCheck(ManagedKeyword $managedKeyword, SerpDevice $device, User $actor, ?string $ipAddress = null): SerpRankSnapshot
    {
        $managedKeyword->loadMissing('article');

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
        $targetUrls = $this->collectTargetUrls($managedKeyword);

        $status = $result->status;
        $targetUrlRank = null;
        $targetUrlFound = false;
        $domainRank = null;
        $bestUrl = $result->foundUrl;
        $bestTitle = $result->foundTitle;
        $matchedUrls = $result->matchedUrls;
        $checkedLimit = $result->checkedLimit ?? $config->search_depth;
        $totalOrganicChecked = $result->totalOrganicResultsChecked;

        if ($status !== SerpCheckStatus::Failed && $status !== SerpCheckStatus::IncompleteCheck) {
            if ($result->rawItems !== []) {
                $companyHost = $targetUrls !== []
                    ? (parse_url($targetUrls[0], PHP_URL_HOST) ?: null)
                    : null;

                $matched = $this->urlMatcher->matchOrganicResults($result->rawItems, $targetUrls, $companyHost);

                $totalOrganicChecked = $matched['total_organic_checked'];
                $targetUrlRank = $matched['target_rank'];
                $targetUrlFound = $matched['target_found'];
                $domainRank = $matched['domain_rank'];
                $bestUrl = $matched['target_matched_url'] ?? $matched['best_domain_url'];
                $bestTitle = $matched['target_matched_title'] ?? $matched['best_domain_title'];
                $matchedUrls = $matched['matched_urls'];

                // When a target article is specified, ranking is "Found" ONLY if that exact target article matched!
                if ($targetUrls !== []) {
                    $status = $targetUrlFound ? SerpCheckStatus::Found : SerpCheckStatus::NotFoundWithinLimit;
                } else {
                    $status = $domainRank !== null ? SerpCheckStatus::Found : SerpCheckStatus::NotFoundWithinLimit;
                }
            } else {
                // Provider returned pre-parsed result: still strictly verify exact target URL match when targetUrls exist.
                $domainRank = ($status === SerpCheckStatus::Found && $result->organicRank !== null && $result->organicRank >= 1)
                    ? $result->organicRank
                    : null;

                if ($targetUrls !== [] && $result->foundUrl !== null) {
                    $normFound = $this->urlMatcher->canonicalizeForMatching($result->foundUrl);
                    foreach ($targetUrls as $target) {
                        if ($normFound !== null && $normFound === $this->urlMatcher->canonicalizeForMatching($target)) {
                            $targetUrlFound = true;
                            $targetUrlRank = $domainRank;
                            break;
                        }
                    }

                    if (! $targetUrlFound) {
                        $status = SerpCheckStatus::NotFoundWithinLimit;
                    }
                } elseif ($targetUrls === [] && $domainRank !== null) {
                    $targetUrlFound = false;
                }
            }
        }

        $matchedArticleId = $targetUrlFound ? $managedKeyword->article_id : null;
        if ($matchedArticleId === null && $bestUrl !== null) {
            try {
                $normalizedFound = $this->urlNormalizer->normalize($bestUrl);
                $matchedArticleId = Article::publishedPosts()
                    ->where('normalized_url_hash', Article::hashNormalizedUrl($normalizedFound))
                    ->value('id');
            } catch (\InvalidArgumentException) {
                $matchedArticleId = null;
            }
        }

        $snapshot = DB::transaction(function () use (
            $managedKeyword,
            $config,
            $device,
            $result,
            $checkedAt,
            $status,
            $domainRank,
            $targetUrlRank,
            $targetUrlFound,
            $matchedArticleId,
            $bestUrl,
            $bestTitle,
            $matchedUrls,
            $totalOrganicChecked,
            $checkedLimit,
            $actor
        ): SerpRankSnapshot {
            $snapshot = SerpRankSnapshot::query()->create([
                'managed_keyword_id' => $managedKeyword->id,
                'tracking_configuration_id' => $config->id,
                'recorded_by' => $actor->id,
                'snapshot_key' => sprintf('rank-%d-%s-%s', $managedKeyword->id, $device->value, Str::uuid()->toString()),
                'provider' => $result->provider,
                'source_type' => $result->provider === 'unconfigured' ? 'provider_unconfigured' : 'serp_api',
                'country_code' => $config->country_code,
                'location_name' => $config->location_name,
                'language_code' => $config->language_code,
                'device' => $device->value,
                'search_depth' => max(1, (int) $checkedLimit),
                'checked_at' => $checkedAt,
                'status' => $status->value,
                'domain_rank' => $domainRank,
                'best_article_id' => $matchedArticleId,
                'best_url' => $bestUrl,
                'best_title' => $bestTitle,
                'target_url' => $managedKeyword->target_url ?: $managedKeyword->article?->normalized_url,
                'target_url_rank' => $targetUrlRank,
                'target_url_found' => $targetUrlFound,
                'matched_urls' => $matchedUrls,
                'total_organic_results_checked' => $totalOrganicChecked,
                'error_code' => $result->errorCode,
                'error_message' => $result->errorMessage,
            ]);

            $config->update([
                'last_checked_at' => $checkedAt,
                'last_status' => $status->value,
                'last_domain_rank' => $domainRank,
                'last_target_url_rank' => $targetUrlRank,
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
                'status' => $status->value,
                'target_url_rank' => $targetUrlRank,
                'domain_rank' => $domainRank,
                'error_code' => $result->errorCode,
            ],
            ipAddress: $ipAddress
        );

        return $snapshot;
    }

    /**
     * Format organic SERP snapshot with strict target-article accuracy and honest failure states.
     *
     * @return array{
     *     state: string,
     *     status_label: string,
     *     rank_label: string,
     *     effective_rank: ?int,
     *     domain_rank: ?int,
     *     absolute_position: ?int,
     *     page_label: string,
     *     variant: string,
     *     checked_at_label: ?string,
     *     source_label: string,
     *     found_url: ?string,
     *     checked_depth: int,
     *     error_message: ?string
     * }
     */
    public function formatSnapshot(?SerpRankSnapshot $snapshot): array
    {
        if ($snapshot === null) {
            return [
                'state' => 'unchecked',
                'status_label' => 'Menunggu Pemeriksaan',
                'rank_label' => 'Belum Diperiksa',
                'effective_rank' => null,
                'domain_rank' => null,
                'absolute_position' => null,
                'page_label' => '—',
                'variant' => 'neutral',
                'checked_at_label' => null,
                'source_label' => 'Data belum tersedia',
                'found_url' => null,
                'checked_depth' => self::DEFAULT_SEARCH_DEPTH,
                'error_message' => null,
            ];
        }

        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $checkedAt = $snapshot->checked_at?->timezone($tz)->format('d M Y, H:i');
        $checkedDepth = max(1, (int) ($snapshot->total_organic_results_checked ?: $snapshot->search_depth ?: self::DEFAULT_SEARCH_DEPTH));

        $sourceLabel = match ($snapshot->provider) {
            'unconfigured' => 'Provider belum dikonfigurasi',
            'manual_observation', 'manual' => 'Observasi Manual Historis',
            default => strtoupper((string) $snapshot->provider),
        };

        if ($snapshot->status === SerpCheckStatus::Failed) {
            $errCode = strtoupper((string) ($snapshot->error_code ?? ''));
            $state = match ($errCode) {
                'PROVIDER_NOT_CONFIGURED', 'PROVIDER_UNAVAILABLE' => 'provider_unavailable',
                'RATE_LIMITED', 'HTTP_429' => 'rate_limited',
                'TIMEOUT' => 'timeout',
                default => 'failed',
            };

            $statusLabel = match ($state) {
                'provider_unavailable' => 'Provider Tidak Tersedia',
                'rate_limited' => 'Rate Limit Tercapai',
                'timeout' => 'Request Timeout',
                default => 'Request Gagal',
            };

            return [
                'state' => $state,
                'status_label' => $statusLabel,
                'rank_label' => $statusLabel,
                'effective_rank' => null,
                'domain_rank' => null,
                'absolute_position' => null,
                'page_label' => '—',
                'variant' => $state === 'provider_unavailable' ? 'warning' : 'fail',
                'checked_at_label' => $checkedAt,
                'source_label' => $sourceLabel,
                'found_url' => null,
                'checked_depth' => $checkedDepth,
                'error_message' => $snapshot->error_message ?: 'Pemeriksaan ranking gagal atau provider belum dikonfigurasi.',
            ];
        }

        if ($snapshot->status === SerpCheckStatus::IncompleteCheck) {
            return [
                'state' => 'incomplete',
                'status_label' => 'Pemeriksaan Belum Lengkap',
                'rank_label' => 'Belum Lengkap',
                'effective_rank' => null,
                'domain_rank' => $snapshot->domain_rank,
                'absolute_position' => null,
                'page_label' => '—',
                'variant' => 'warning',
                'checked_at_label' => $checkedAt,
                'source_label' => $sourceLabel,
                'found_url' => $snapshot->best_url,
                'checked_depth' => $checkedDepth,
                'error_message' => $snapshot->error_message,
            ];
        }

        if ($snapshot->status === SerpCheckStatus::NotFoundWithinLimit) {
            return [
                'state' => 'not_found',
                'status_label' => "Tidak ditemukan dalam {$checkedDepth} hasil organik yang diperiksa",
                'rank_label' => "Di luar {$checkedDepth} hasil",
                'effective_rank' => null,
                'domain_rank' => $snapshot->domain_rank,
                'absolute_position' => null,
                'page_label' => "Tidak ditemukan (batas {$checkedDepth} organik)",
                'variant' => 'neutral',
                'checked_at_label' => $checkedAt,
                'source_label' => $sourceLabel,
                'found_url' => null,
                'checked_depth' => $checkedDepth,
                'error_message' => null,
            ];
        }

        // Prioritize target article rank when target URL is tracked; fall back to domain_rank only when no target URL was bound.
        $effectiveRank = $snapshot->target_url !== null
            ? $snapshot->target_url_rank
            : ($snapshot->target_url_rank ?? $snapshot->domain_rank);

        if ($effectiveRank === null || $effectiveRank < 1) {
            return [
                'state' => 'not_found',
                'status_label' => "Tidak ditemukan dalam {$checkedDepth} hasil organik yang diperiksa",
                'rank_label' => "Di luar {$checkedDepth} hasil",
                'effective_rank' => null,
                'domain_rank' => $snapshot->domain_rank,
                'absolute_position' => null,
                'page_label' => "Tidak ditemukan (batas {$checkedDepth} organik)",
                'variant' => 'neutral',
                'checked_at_label' => $checkedAt,
                'source_label' => $sourceLabel,
                'found_url' => null,
                'checked_depth' => $checkedDepth,
                'error_message' => null,
            ];
        }

        $absolutePos = null;
        if (is_array($snapshot->matched_urls)) {
            foreach ($snapshot->matched_urls as $entry) {
                if (is_array($entry) && ! empty($entry['is_target']) && isset($entry['absolute_position'])) {
                    $absolutePos = (int) $entry['absolute_position'];
                    break;
                }
            }
        }

        $pageNum = (int) ceil($effectiveRank / 10);
        $variant = match (true) {
            $effectiveRank <= 10 => 'pass',
            $effectiveRank <= 20 => 'info',
            default => 'warning',
        };

        return [
            'state' => 'found',
            'status_label' => 'Ranking Ditemukan',
            'rank_label' => '#'.$effectiveRank,
            'effective_rank' => $effectiveRank,
            'domain_rank' => $snapshot->domain_rank,
            'absolute_position' => $absolutePos,
            'page_label' => 'Halaman '.$pageNum,
            'variant' => $variant,
            'checked_at_label' => $checkedAt,
            'source_label' => $sourceLabel,
            'found_url' => $snapshot->best_url,
            'checked_depth' => $checkedDepth,
            'error_message' => null,
        ];
    }

    /**
     * Compute rank movement between two valid Found snapshots of the SAME device.
     * Positive delta means improved (e.g. #10 -> #7 = +3). Never fabricates movement.
     *
     * @return array{delta: ?int, label: string, variant: string}
     */
    public function computeDelta(?SerpRankSnapshot $current, ?SerpRankSnapshot $previous): array
    {
        $currRank = $current !== null ? $this->formatSnapshot($current)['effective_rank'] : null;
        $prevRank = $previous !== null ? $this->formatSnapshot($previous)['effective_rank'] : null;

        if ($currRank === null || $prevRank === null) {
            return ['delta' => null, 'label' => '—', 'variant' => 'neutral'];
        }

        $delta = $prevRank - $currRank;

        return match (true) {
            $delta > 0 => ['delta' => $delta, 'label' => '+'.$delta.' naik', 'variant' => 'pass'],
            $delta < 0 => ['delta' => $delta, 'label' => $delta.' turun', 'variant' => 'fail'],
            default => ['delta' => 0, 'label' => 'Tetap', 'variant' => 'neutral'],
        };
    }

    /**
     * Build Chart.js dataset comparing Desktop and Mobile actual history WITHOUT interpolating missing dates.
     *
     * @param  Collection<int, SerpRankSnapshot>  $desktopSnapshots
     * @param  Collection<int, SerpRankSnapshot>  $mobileSnapshots
     * @return array{labels: list<string>, desktop: list<?int>, mobile: list<?int>}
     */
    public function buildHistoryChartData(Collection $desktopSnapshots, Collection $mobileSnapshots): array
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $pointsByTimestamp = [];

        foreach ($desktopSnapshots as $snap) {
            $rank = $this->formatSnapshot($snap)['effective_rank'];
            if ($rank === null || $snap->checked_at === null) {
                continue;
            }
            $dayKey = $snap->checked_at->timezone($tz)->format('Y-m-d H:i');
            $pointsByTimestamp[$dayKey]['desktop'] = $rank;
            $pointsByTimestamp[$dayKey]['label'] = $snap->checked_at->timezone($tz)->format('d M H:i');
        }

        foreach ($mobileSnapshots as $snap) {
            $rank = $this->formatSnapshot($snap)['effective_rank'];
            if ($rank === null || $snap->checked_at === null) {
                continue;
            }
            $dayKey = $snap->checked_at->timezone($tz)->format('Y-m-d H:i');
            $pointsByTimestamp[$dayKey]['mobile'] = $rank;
            $pointsByTimestamp[$dayKey]['label'] = $snap->checked_at->timezone($tz)->format('d M H:i');
        }

        ksort($pointsByTimestamp);

        $labels = [];
        $desktop = [];
        $mobile = [];

        foreach ($pointsByTimestamp as $point) {
            $labels[] = $point['label'];
            $desktop[] = $point['desktop'] ?? null;
            $mobile[] = $point['mobile'] ?? null;
        }

        return [
            'labels' => $labels,
            'desktop' => $desktop,
            'mobile' => $mobile,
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

    public function resolvePeriodStart(string $period): ?CarbonImmutable
    {
        $now = CarbonImmutable::now((string) config('app.timezone', 'Asia/Jakarta'));

        return match ($period) {
            '7d' => $now->subDays(7),
            '30d' => $now->subDays(30),
            '90d' => $now->subDays(90),
            default => null,
        };
    }

    /**
     * Collect all authoritative URLs identifying the exact target article (including canonical/final URL from latest audit).
     *
     * @return list<string>
     */
    private function collectTargetUrls(ManagedKeyword $managedKeyword): array
    {
        $urls = [];

        if (filled($managedKeyword->target_url)) {
            $urls[] = (string) $managedKeyword->target_url;
        }

        $article = $managedKeyword->article;
        if ($article !== null) {
            if (filled($article->normalized_url)) {
                $urls[] = (string) $article->normalized_url;
            }
            if (filled($article->url)) {
                $urls[] = (string) $article->url;
            }

            $latestAudit = Audit::query()
                ->with(['checks' => static fn ($q) => $q->where('check_key', 'canonical_tag')])
                ->where('article_id', $article->id)
                ->latest('id')
                ->first(['id', 'article_id', 'final_url']);

            if ($latestAudit !== null) {
                if (filled($latestAudit->final_url)) {
                    $urls[] = (string) $latestAudit->final_url;
                }

                $canonicalCheck = $latestAudit->checks->first();
                $evidence = is_array($canonicalCheck?->evidence) ? $canonicalCheck->evidence : [];
                $canonicalUrl = $evidence['canonical_url'] ?? $evidence['canonical'] ?? null;
                if (is_string($canonicalUrl) && filled($canonicalUrl)) {
                    $urls[] = trim($canonicalUrl);
                }
            }
        }

        return array_values(array_unique(array_filter($urls)));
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
