<?php

namespace App\Services\Serp;

use App\Enums\SerpCheckStatus;
use App\Models\Article;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use App\Services\Google\OAuth\GscConnectionService;
use InvalidArgumentException;

class SerpResultMatcher
{
    public function __construct(
        private readonly DomainAllowlistService $allowlistService,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly GscConnectionService $gscConnectionService,
    ) {}

    /**
     * Resolve effective company allowed hosts (allowlist settings/config, falling back to active GSC property host).
     *
     * @return list<string>
     */
    public function resolveCompanyHosts(): array
    {
        $hosts = $this->allowlistService->getAllowedHosts();
        if ($hosts !== []) {
            return $hosts;
        }

        $connection = $this->gscConnectionService->activeConnection();
        $propertyUrl = trim((string) ($connection?->property_url ?? ''));
        if ($propertyUrl === '') {
            return [];
        }

        if (str_starts_with(strtolower($propertyUrl), 'sc-domain:')) {
            $domain = strtolower(trim(substr($propertyUrl, strlen('sc-domain:'))));

            return $this->allowlistService->sanitizeHostList([$domain, '*.'.$domain]);
        }

        $host = $this->urlNormalizer->extractHost($propertyUrl);

        return $host !== null ? $this->allowlistService->sanitizeHostList([$host]) : [];
    }

    /**
     * Match organic SERP results against company allowlisted domain(s) and optional manual target URL.
     *
     * - Strictly checks results within the configured depth limit (default 30).
     * - Returns ALL company URLs found, marking the best-positioned URL.
     * - Never substitutes Domain Ranking for Target URL Ranking.
     * - Never matches articles by slug/title similarity; only exact normalized URL matching.
     *
     * @param  list<SerpOrganicResult>  $organicResults
     * @param  list<string>|null  $overrideAllowedHosts
     * @return array{
     *     status: SerpCheckStatus,
     *     domain_rank: ?int,
     *     best_article_id: ?int,
     *     best_url: ?string,
     *     best_title: ?string,
     *     target_url_rank: ?int,
     *     target_url_found: bool,
     *     matched_urls: list<array{
     *         position: int,
     *         url: string,
     *         normalized_url: string,
     *         title: string,
     *         article_id: ?int,
     *         article_title: ?string,
     *         is_best: bool,
     *         is_target: bool
     *     }>,
     *     total_organic_checked: int
     * }
     */
    public function match(
        array $organicResults,
        int $depth = 30,
        ?string $targetUrl = null,
        ?array $overrideAllowedHosts = null,
    ): array {
        $allowedHosts = $overrideAllowedHosts ?? $this->resolveCompanyHosts();
        $normalizedTargetUrl = $this->safeNormalizeUrl($targetUrl);

        // Sort strictly by organic integer position ascending and enforce depth limit.
        $withinDepth = array_values(array_filter(
            $organicResults,
            static fn (SerpOrganicResult $item): bool => $item->position >= 1 && $item->position <= $depth
        ));

        usort($withinDepth, static fn (SerpOrganicResult $a, SerpOrganicResult $b): int => $a->position <=> $b->position);

        $companyMatches = [];
        $normalizedUrlList = [];

        foreach ($withinDepth as $item) {
            $normalizedUrl = $this->safeNormalizeUrl($item->url);
            if ($normalizedUrl === null) {
                continue;
            }

            $host = $this->urlNormalizer->extractHost($normalizedUrl);
            if (! $this->allowlistService->isHostAllowed($host, $allowedHosts)) {
                continue;
            }

            $companyMatches[] = [
                'position' => $item->position,
                'url' => $item->url,
                'normalized_url' => $normalizedUrl,
                'title' => $item->title,
            ];
            $normalizedUrlList[] = $normalizedUrl;
        }

        if ($companyMatches === []) {
            return [
                'status' => SerpCheckStatus::NotFoundWithinLimit,
                'domain_rank' => null,
                'best_article_id' => null,
                'best_url' => null,
                'best_title' => null,
                'target_url_rank' => null,
                'target_url_found' => false,
                'matched_urls' => [],
                'total_organic_checked' => count($withinDepth),
            ];
        }

        $articlesByNormalizedUrl = $this->lookupArticlesByNormalizedUrls(array_values(array_unique($normalizedUrlList)));

        $bestIndex = 0;
        $targetRank = null;
        $targetFound = false;
        $enriched = [];

        foreach ($companyMatches as $idx => $match) {
            $article = $articlesByNormalizedUrl[$match['normalized_url']] ?? null;
            $isTarget = $normalizedTargetUrl !== null && $match['normalized_url'] === $normalizedTargetUrl;

            if ($isTarget && $targetRank === null) {
                $targetRank = $match['position'];
                $targetFound = true;
            }

            $enriched[] = [
                'position' => $match['position'],
                'url' => $match['url'],
                'normalized_url' => $match['normalized_url'],
                'title' => $match['title'],
                'article_id' => $article?->id,
                'article_title' => $article?->title,
                'is_best' => $idx === $bestIndex,
                'is_target' => $isTarget,
            ];
        }

        $best = $enriched[$bestIndex];

        return [
            'status' => SerpCheckStatus::Found,
            'domain_rank' => $best['position'],
            'best_article_id' => $best['article_id'],
            'best_url' => $best['url'],
            'best_title' => $best['article_title'] ?: ($best['title'] !== '' ? $best['title'] : null),
            'target_url_rank' => $targetRank,
            'target_url_found' => $targetFound,
            'matched_urls' => $enriched,
            'total_organic_checked' => count($withinDepth),
        ];
    }

    public function safeNormalizeUrl(?string $url): ?string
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

    /**
     * Exact normalized URL lookup against internal articles table (never matches by slug or title similarity).
     *
     * @param  list<string>  $normalizedUrls
     * @return array<string, Article>
     */
    private function lookupArticlesByNormalizedUrls(array $normalizedUrls): array
    {
        if ($normalizedUrls === []) {
            return [];
        }

        $hashes = array_values(array_unique(array_map(
            static fn (string $url): string => hash('sha256', $url),
            $normalizedUrls
        )));

        $candidates = [];
        foreach ($normalizedUrls as $url) {
            $candidates[] = $url;
            if (! str_ends_with($url, '/')) {
                $candidates[] = $url.'/';
            }
        }

        $articles = Article::query()
            ->select(['id', 'url', 'normalized_url', 'normalized_url_hash', 'title'])
            ->where(function ($q) use ($hashes, $candidates): void {
                $q->whereIn('normalized_url_hash', $hashes)
                    ->orWhereIn('normalized_url', $candidates)
                    ->orWhereIn('url', $candidates);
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
}
