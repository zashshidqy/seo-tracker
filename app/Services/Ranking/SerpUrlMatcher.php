<?php

namespace App\Services\Ranking;

/**
 * Deterministic organic SERP result parser & target-article URL matcher.
 *
 * Guarantees:
 * - Excludes Google Ads, sponsored placements, shopping, maps, PAA, and AI Overview items.
 * - Normalizes trailing slashes, scheme (http/https), host casing, fragments, and tracking query params (utm_*, fbclid, gclid, etc.).
 * - Matches exact target article URL (including canonical URL and final redirect URL when provided).
 * - NEVER mistakes another article from the same domain as the target article.
 */
class SerpUrlMatcher
{
    /**
     * Query parameters that are purely tracking/attribution and must not break exact article matching.
     *
     * @var list<string>
     */
    private const TRACKING_PARAM_PREFIXES = [
        'utm_',
    ];

    /**
     * @var list<string>
     */
    private const TRACKING_PARAMS = [
        'fbclid',
        'gclid',
        'gbraid',
        'wbraid',
        'dclid',
        'msclkid',
        'mc_cid',
        'mc_eid',
        'igshid',
        'ref',
        'ref_src',
        'si',
        'srsltid',
        '_ga',
        '_gl',
    ];

    /**
     * Non-organic SERP result types that must ALWAYS be excluded from organic ranking.
     *
     * @var list<string>
     */
    private const NON_ORGANIC_TYPES = [
        'ad',
        'ads',
        'paid',
        'sponsored',
        'sponsored_result',
        'shopping',
        'product_ad',
        'local_pack',
        'maps',
        'people_also_ask',
        'related_searches',
        'knowledge_panel',
        'ai_overview',
        'carousel',
    ];

    /**
     * Evaluate raw SERP results strictly against target article URL(s) and optional company host.
     *
     * @param  list<array<string, mixed>>  $rawItems
     * @param  list<string>  $targetUrls  Primary target article URL + optional canonical URL(s)
     * @return array{
     *     total_organic_checked: int,
     *     target_rank: ?int,
     *     target_found: bool,
     *     target_matched_url: ?string,
     *     target_matched_title: ?string,
     *     target_absolute_position: ?int,
     *     domain_rank: ?int,
     *     best_domain_url: ?string,
     *     best_domain_title: ?string,
     *     matched_urls: list<array{position: int, absolute_position: ?int, url: string, final_url: ?string, canonical_url: ?string, title: ?string, is_target: bool}>
     * }
     */
    public function matchOrganicResults(array $rawItems, array $targetUrls, ?string $companyHost = null): array
    {
        $normalizedTargets = [];
        $derivedHost = $companyHost !== null ? $this->normalizeHost($companyHost) : null;

        foreach ($targetUrls as $url) {
            $norm = $this->canonicalizeForMatching($url);
            if ($norm !== null) {
                $normalizedTargets[$norm] = true;
                if ($derivedHost === null) {
                    $derivedHost = $this->extractNormalizedHost($url);
                }
            }
        }

        $organicCounter = 0;
        $targetRank = null;
        $targetMatchedUrl = null;
        $targetMatchedTitle = null;
        $targetAbsolutePos = null;
        $domainRank = null;
        $bestDomainUrl = null;
        $bestDomainTitle = null;
        $matchedUrls = [];

        foreach ($rawItems as $item) {
            if (! $this->isOrganicItem($item)) {
                continue;
            }

            $organicCounter++;
            $organicPosition = isset($item['organic_position']) && is_numeric($item['organic_position'])
                ? max(1, (int) $item['organic_position'])
                : (isset($item['position']) && is_numeric($item['position']) ? max(1, (int) $item['position']) : $organicCounter);

            $absolutePosition = isset($item['absolute_position']) && is_numeric($item['absolute_position'])
                ? max(1, (int) $item['absolute_position'])
                : null;

            $candidateUrls = array_values(array_filter([
                isset($item['url']) && is_string($item['url']) ? trim($item['url']) : null,
                isset($item['final_url']) && is_string($item['final_url']) ? trim($item['final_url']) : null,
                isset($item['canonical_url']) && is_string($item['canonical_url']) ? trim($item['canonical_url']) : null,
            ]));

            if ($candidateUrls === []) {
                continue;
            }

            $primaryUrl = $candidateUrls[0];
            $title = isset($item['title']) && is_string($item['title']) ? trim($item['title']) : null;

            $isTarget = false;
            $isSameDomain = false;

            foreach ($candidateUrls as $candidateUrl) {
                $normCandidate = $this->canonicalizeForMatching($candidateUrl);
                if ($normCandidate !== null && isset($normalizedTargets[$normCandidate])) {
                    $isTarget = true;
                }

                if ($derivedHost !== null) {
                    $candHost = $this->extractNormalizedHost($candidateUrl);
                    if ($candHost !== null && $candHost === $derivedHost) {
                        $isSameDomain = true;
                    }
                }
            }

            if ($isTarget && $targetRank === null) {
                $targetRank = $organicPosition;
                $targetMatchedUrl = $item['final_url'] ?? $primaryUrl;
                $targetMatchedTitle = $title;
                $targetAbsolutePos = $absolutePosition;
            }

            if (($isSameDomain || $isTarget) && $domainRank === null) {
                $domainRank = $organicPosition;
                $bestDomainUrl = $item['final_url'] ?? $primaryUrl;
                $bestDomainTitle = $title;
            }

            if ($isSameDomain || $isTarget) {
                $matchedUrls[] = [
                    'position' => $organicPosition,
                    'absolute_position' => $absolutePosition,
                    'url' => $primaryUrl,
                    'final_url' => isset($item['final_url']) && is_string($item['final_url']) ? trim($item['final_url']) : null,
                    'canonical_url' => isset($item['canonical_url']) && is_string($item['canonical_url']) ? trim($item['canonical_url']) : null,
                    'title' => $title,
                    'is_target' => $isTarget,
                ];
            }
        }

        return [
            'total_organic_checked' => $organicCounter,
            'target_rank' => $targetRank,
            'target_found' => $targetRank !== null,
            'target_matched_url' => $targetMatchedUrl,
            'target_matched_title' => $targetMatchedTitle,
            'target_absolute_position' => $targetAbsolutePos,
            'domain_rank' => $domainRank,
            'best_domain_url' => $bestDomainUrl,
            'best_domain_title' => $bestDomainTitle,
            'matched_urls' => $matchedUrls,
        ];
    }

    /**
     * Normalize URL specifically for deterministic article identity comparison:
     * - Scheme-agnostic (http == https)
     * - Host lowercased and stripped of leading `www.`
     * - Trailing slash removed on non-root paths
     * - Tracking query parameters removed (utm_*, fbclid, gclid, etc.)
     * - Fragments removed
     */
    public function canonicalizeForMatching(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $parsed = parse_url(trim($url));
        if (! is_array($parsed) || empty($parsed['host'])) {
            return null;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? 'https'));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $host = $this->normalizeHost((string) $parsed['host']);
        $path = (string) ($parsed['path'] ?? '/');
        $path = preg_replace('#/+#', '/', $path) ?: '/';
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }
        $path = strtolower($path);

        $cleanQuery = '';
        if (! empty($parsed['query'])) {
            parse_str($parsed['query'], $params);
            if (is_array($params)) {
                $filtered = [];
                foreach ($params as $key => $value) {
                    $lowerKey = strtolower((string) $key);
                    if ($this->isTrackingParam($lowerKey)) {
                        continue;
                    }
                    $filtered[$lowerKey] = $value;
                }
                ksort($filtered);
                if ($filtered !== []) {
                    $cleanQuery = '?'.http_build_query($filtered);
                }
            }
        }

        return $host.$path.$cleanQuery;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function isOrganicItem(array $item): bool
    {
        if (array_key_exists('is_organic', $item) && $item['is_organic'] === false) {
            return false;
        }

        if (! empty($item['is_sponsored']) || ! empty($item['is_ad']) || ! empty($item['sponsored'])) {
            return false;
        }

        $type = strtolower(trim((string) ($item['type'] ?? 'organic')));
        if ($type !== '' && in_array($type, self::NON_ORGANIC_TYPES, true)) {
            return false;
        }

        return true;
    }

    private function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));
        if (str_starts_with($host, 'www.')) {
            return substr($host, 4);
        }

        return $host;
    }

    private function extractNormalizedHost(string $url): ?string
    {
        $host = parse_url(trim($url), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $this->normalizeHost($host) : null;
    }

    private function isTrackingParam(string $key): bool
    {
        if (in_array($key, self::TRACKING_PARAMS, true)) {
            return true;
        }

        foreach (self::TRACKING_PARAM_PREFIXES as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
