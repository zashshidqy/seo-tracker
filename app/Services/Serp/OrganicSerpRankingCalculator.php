<?php

namespace App\Services\Serp;

use App\Enums\SerpCheckStatus;
use App\Models\Article;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use InvalidArgumentException;

/**
 * Computes sequential Organic Ranking (#1..#30) while strictly excluding Sponsored/Ads
 * and all non-organic SERP blocks (People Also Ask, Knowledge Panel, Local Pack, AI Overview, etc.).
 */
class OrganicSerpRankingCalculator
{
    public const MAX_ORGANIC_DEPTH = 30;

    /**
     * SERP element types counted as standard organic website listings.
     *
     * @var list<string>
     */
    public const COUNTED_ORGANIC_TYPES = [
        'organic',
        'organic_rich_result',
    ];

    /**
     * Non-organic SERP blocks that MUST NEVER increment organic position counters.
     *
     * @var list<string>
     */
    public const EXCLUDED_NON_ORGANIC_TYPES = [
        'sponsored',
        'sponsored_result',
        'sponsored_results',
        'ads',
        'ad',
        'iklan',
        'advertisement',
        'people_also_ask',
        'related_searches',
        'knowledge_panel',
        'navigation',
        'local_pack',
        'google_maps',
        'image_carousel',
        'video_carousel',
        'ai_overview',
    ];

    public function __construct(
        private readonly DomainAllowlistService $allowlistService,
        private readonly UrlNormalizer $urlNormalizer,
    ) {}

    public static function isOrganicListingType(string $type, bool $isSponsored = false): bool
    {
        if ($isSponsored) {
            return false;
        }

        $normalized = strtolower(trim($type));

        if (in_array($normalized, self::EXCLUDED_NON_ORGANIC_TYPES, true)) {
            return false;
        }

        return in_array($normalized, self::COUNTED_ORGANIC_TYPES, true);
    }

    /**
     * Evaluate an ordered list of raw SERP blocks observed in a session, exclude all ads/non-organic blocks,
     * assign sequential integer organic positions (#1..$maxDepth), and match company article URLs.
     *
     * @param  list<array{type?: string, is_sponsored?: bool, url?: string, canonical_url?: ?string, title?: string}>  $rawListings
     * @param  list<string>  $allowedHosts
     * @return array{
     *     status: SerpCheckStatus,
     *     organic_checked_count: int,
     *     ads_excluded_count: int,
     *     non_organic_excluded_count: int,
     *     domain_best_rank: ?int,
     *     target_url_rank: ?int,
     *     target_url_found: bool,
     *     matched_articles: list<array{
     *         organic_position: int,
     *         url: string,
     *         normalized_url: string,
     *         title: string,
     *         article_id: ?int,
     *         article_title: ?string,
     *         is_best: bool,
     *         is_target: bool
     *     }>
     * }
     */
    public function calculate(
        array $rawListings,
        array $allowedHosts,
        ?string $targetUrl = null,
        int $maxDepth = self::MAX_ORGANIC_DEPTH,
        bool $completedFullDepthCheck = true,
    ): array {
        $normalizedTarget = $this->safeNormalizeUrl($targetUrl);
        $organicPosition = 0;
        $adsExcluded = 0;
        $nonOrganicExcluded = 0;
        $companyMatches = [];
        $seenNormalizedUrls = [];

        foreach ($rawListings as $item) {
            $type = strtolower(trim((string) ($item['type'] ?? 'organic')));
            $isSponsored = (bool) ($item['is_sponsored'] ?? false);

            if (! self::isOrganicListingType($type, $isSponsored)) {
                if ($isSponsored || in_array($type, ['sponsored', 'sponsored_result', 'sponsored_results', 'ads', 'ad', 'iklan', 'advertisement'], true)) {
                    $adsExcluded++;
                } else {
                    $nonOrganicExcluded++;
                }

                continue;
            }

            if ($organicPosition >= $maxDepth) {
                break;
            }

            $organicPosition++;

            $rawUrl = trim((string) ($item['url'] ?? ''));
            $canonicalUrl = trim((string) ($item['canonical_url'] ?? ''));
            $normalizedUrl = $this->safeNormalizeUrl($canonicalUrl !== '' ? $canonicalUrl : $rawUrl);
            if ($normalizedUrl === null) {
                continue;
            }

            $host = $this->urlNormalizer->extractHost($normalizedUrl);
            if (! $this->allowlistService->isHostAllowed($host, $allowedHosts)) {
                continue;
            }

            if (isset($seenNormalizedUrls[$normalizedUrl])) {
                continue;
            }
            $seenNormalizedUrls[$normalizedUrl] = true;

            $companyMatches[] = [
                'organic_position' => $organicPosition,
                'url' => $rawUrl !== '' ? $rawUrl : $normalizedUrl,
                'normalized_url' => $normalizedUrl,
                'title' => trim((string) ($item['title'] ?? '')),
            ];
        }

        if ($companyMatches === []) {
            $status = ($completedFullDepthCheck && $organicPosition >= $maxDepth)
                ? SerpCheckStatus::NotFoundWithinLimit
                : SerpCheckStatus::IncompleteCheck;

            return [
                'status' => $status,
                'organic_checked_count' => $organicPosition,
                'ads_excluded_count' => $adsExcluded,
                'non_organic_excluded_count' => $nonOrganicExcluded,
                'domain_best_rank' => null,
                'target_url_rank' => null,
                'target_url_found' => false,
                'matched_articles' => [],
            ];
        }

        $articlesMap = $this->lookupArticlesByExactNormalizedUrl(array_column($companyMatches, 'normalized_url'));

        $enriched = [];
        $targetRank = null;
        $targetFound = false;

        foreach ($companyMatches as $idx => $match) {
            $article = $articlesMap[$match['normalized_url']] ?? null;
            $isTarget = $normalizedTarget !== null && $match['normalized_url'] === $normalizedTarget;

            if ($isTarget && $targetRank === null) {
                $targetRank = $match['organic_position'];
                $targetFound = true;
            }

            $enriched[] = [
                'organic_position' => $match['organic_position'],
                'url' => $match['url'],
                'normalized_url' => $match['normalized_url'],
                'title' => $match['title'],
                'article_id' => $article?->id,
                'article_title' => $article?->title,
                'is_best' => $idx === 0,
                'is_target' => $isTarget,
            ];
        }

        return [
            'status' => SerpCheckStatus::Found,
            'organic_checked_count' => $organicPosition,
            'ads_excluded_count' => $adsExcluded,
            'non_organic_excluded_count' => $nonOrganicExcluded,
            'domain_best_rank' => $enriched[0]['organic_position'],
            'target_url_rank' => $targetRank,
            'target_url_found' => $targetFound,
            'matched_articles' => $enriched,
        ];
    }

    /**
     * Exact normalized URL matching only — never matches by slug or title similarity.
     *
     * @param  list<string>  $normalizedUrls
     * @return array<string, Article>
     */
    private function lookupArticlesByExactNormalizedUrl(array $normalizedUrls): array
    {
        if ($normalizedUrls === []) {
            return [];
        }

        $hashes = array_values(array_unique(array_map(
            static fn (string $u): string => hash('sha256', $u),
            $normalizedUrls
        )));

        $articles = Article::query()
            ->select(['id', 'url', 'normalized_url', 'normalized_url_hash', 'title'])
            ->where(function ($q) use ($hashes, $normalizedUrls): void {
                $q->whereIn('normalized_url_hash', $hashes)
                    ->orWhereIn('normalized_url', $normalizedUrls);
            })
            ->get();

        $map = [];
        foreach ($articles as $article) {
            $norm = $this->safeNormalizeUrl($article->normalized_url ?: $article->url);
            if ($norm !== null && ! isset($map[$norm])) {
                $map[$norm] = $article;
            }
        }

        return $map;
    }

    private function safeNormalizeUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        try {
            return $this->urlNormalizer->normalize($url);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
