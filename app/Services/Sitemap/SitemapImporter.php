<?php

namespace App\Services\Sitemap;

use App\Enums\ArticleSource;
use App\Models\Article;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Articles\ArticleTitleResolver;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\FocusKeywordSyncService;
use App\Services\Articles\UrlNormalizer;
use App\Services\Settings\ApplicationSettingsService;
use App\Services\WordPress\WordPressPostSyncService;
use App\Services\WordPress\YoastFocusKeyphraseResolver;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SitemapImporter
{
    public const MAX_DEPTH = 2;

    public const MAX_CHILD_SITEMAPS = 20;

    public const MAX_URLS = 500;

    /**
     * Default WordPress non-article path patterns excluded from candidate articles.
     *
     * @var list<string>
     */
    private const EXCLUDED_PATH_PATTERNS = [
        '#/tag(/|$)#i',
        '#/category(/|$)#i',
        '#/author(/|$)#i',
        '#/feed(/|$)#i',
        '#/page/\d+(/|$)#i',
        '#/wp-content(/|$)#i',
        '#/wp-admin(/|$)#i',
        '#/wp-includes(/|$)#i',
        '#/attachment(/|$)#i',
        '#/product(/|$)#i',
        '#/products(/|$)#i',
        '#/shop(/|$)#i',
        '#/portfolio(/|$)#i',
        '#/pgs-portfolio(/|$)#i',
        '#/project(/|$)#i',
        '#/cart(/|$)#i',
        '#/checkout(/|$)#i',
        '#/my-account(/|$)#i',
        '#\.(jpg|jpeg|png|gif|webp|svg|pdf|zip|xml|css|js)$#i',
    ];

    /**
     * Child sitemap filename patterns that explicitly belong to non-post WordPress content types.
     *
     * @var list<string>
     */
    private const EXCLUDED_CHILD_SITEMAP_PATTERNS = [
        '#page-sitemap#i',
        '#product[-_]?sitemap#i',
        '#portfolio[-_]?sitemap#i',
        '#pgs[-_]?portfolio#i',
        '#category[-_]?sitemap#i',
        '#post_tag[-_]?sitemap#i',
        '#tag[-_]?sitemap#i',
        '#author[-_]?sitemap#i',
        '#product_cat#i',
        '#product_tag#i',
        '#wp-sitemap-posts-(?!post\b)(?!\d+\b)[a-z][a-z0-9_-]*#i',
        '#wp-sitemap-taxonomies-#i',
        '#wp-sitemap-users-#i',
    ];

    public function __construct(
        private readonly SitemapParser $parser,
        private readonly UrlNormalizer $normalizer,
        private readonly DomainAllowlistService $allowlistService,
        private readonly ApplicationSettingsService $settingsService,
        private readonly ActivityLogger $activityLogger,
        private readonly ArticleTitleResolver $titleResolver,
        private readonly YoastFocusKeyphraseResolver $yoastResolver,
        private readonly FocusKeywordSyncService $focusKeywordSyncService,
        private readonly WordPressPostSyncService $wordPressPostSyncService,
    ) {}

    /**
     * Fetch and import candidate article URLs from an allowlisted WordPress sitemap URL.
     *
     * @return array{
     *     imported: int,
     *     skipped_duplicate: int,
     *     keywords_synced: int,
     *     invalid: int,
     *     unsupported: int,
     *     failed: int,
     *     sitemaps_processed: int,
     *     errors: list<string>
     * }
     */
    public function import(string $sitemapUrl, User $actor, ?string $ipAddress = null): array
    {
        $summary = [
            'imported' => 0,
            'skipped_duplicate' => 0,
            'keywords_synced' => 0,
            'invalid' => 0,
            'unsupported' => 0,
            'failed' => 0,
            'sitemaps_processed' => 0,
            'errors' => [],
        ];

        $settings = $this->settingsService->all();
        $visitedSitemaps = [];
        $seenHashes = [];
        $publishedPostsResult = $this->wordPressPostSyncService->fetchPublishedPostsMap($sitemapUrl);
        $publishedPostsMap = $publishedPostsResult['available'] ? $publishedPostsResult['posts'] : null;
        $restTitleMap = $publishedPostsMap !== null
            ? array_filter(array_map(static fn (array $post): ?string => $post['title'], $publishedPostsMap), static fn (?string $t): bool => $t !== null)
            : $this->titleResolver->fetchWordPressRestTitleMap($sitemapUrl);
        $yoastKeywordMap = $publishedPostsMap !== null
            ? array_map(static fn (array $post): array => $post['yoast'], $publishedPostsMap)
            : $this->yoastResolver->fetchFocusKeyphraseMap($sitemapUrl);

        $this->processSitemap(
            url: $sitemapUrl,
            depth: 0,
            actor: $actor,
            settings: $settings,
            visitedSitemaps: $visitedSitemaps,
            seenHashes: $seenHashes,
            summary: $summary,
            restTitleMap: $restTitleMap,
            yoastKeywordMap: $yoastKeywordMap,
            publishedPostsMap: $publishedPostsMap,
        );

        $this->activityLogger->log(
            action: 'articles.imported.sitemap',
            actor: $actor,
            metadata: [
                'sitemap_url' => $sitemapUrl,
                'imported' => $summary['imported'],
                'skipped_duplicate' => $summary['skipped_duplicate'],
                'keywords_synced' => $summary['keywords_synced'],
                'invalid' => $summary['invalid'],
                'unsupported' => $summary['unsupported'],
                'failed' => $summary['failed'],
                'sitemaps_processed' => $summary['sitemaps_processed'],
            ],
            ipAddress: $ipAddress
        );

        return $summary;
    }

    public function isArticleCandidate(string $normalizedUrl): bool
    {
        $parts = parse_url($normalizedUrl);
        $path = $parts['path'] ?? '/';
        $query = $parts['query'] ?? '';

        if ($path === '/' || $path === '') {
            return false;
        }

        if ($query !== '' && preg_match('/(^|&)s=/i', $query) === 1) {
            return false;
        }

        foreach (self::EXCLUDED_PATH_PATTERNS as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return false;
            }
        }

        return true;
    }

    public function isAllowedChildSitemap(string $childSitemapUrl): bool
    {
        $path = strtolower((string) (parse_url($childSitemapUrl, PHP_URL_PATH) ?? ''));
        foreach (self::EXCLUDED_CHILD_SITEMAP_PATTERNS as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, bool>  $visitedSitemaps
     * @param  array<string, bool>  $seenHashes
     * @param  array<string, mixed>  $summary
     * @param  ?array<string, array<string, mixed>>  $publishedPostsMap
     */
    private function processSitemap(
        string $url,
        int $depth,
        User $actor,
        array $settings,
        array &$visitedSitemaps,
        array &$seenHashes,
        array &$summary,
        array $restTitleMap = [],
        array $yoastKeywordMap = [],
        ?array $publishedPostsMap = null,
    ): void {
        if ($depth > self::MAX_DEPTH) {
            $summary['failed']++;
            $summary['errors'][] = 'Kedalaman sitemap index melebihi batas maksimal ('.self::MAX_DEPTH.').';

            return;
        }

        if ($summary['sitemaps_processed'] >= self::MAX_CHILD_SITEMAPS) {
            $summary['errors'][] = 'Batas maksimal '.self::MAX_CHILD_SITEMAPS.' file sitemap tercapai.';

            return;
        }

        try {
            $normalizedSitemapUrl = $this->normalizer->normalize($url);
        } catch (\InvalidArgumentException $exception) {
            $summary['failed']++;
            $summary['errors'][] = "URL sitemap tidak valid: {$exception->getMessage()}";

            return;
        }

        if (! $this->allowlistService->isHostAllowed($this->normalizer->extractHost($normalizedSitemapUrl))) {
            $summary['failed']++;
            $summary['errors'][] = "Host sitemap berada di luar domain allowlist: {$normalizedSitemapUrl}";

            return;
        }

        if (isset($visitedSitemaps[$normalizedSitemapUrl])) {
            return;
        }

        $visitedSitemaps[$normalizedSitemapUrl] = true;
        $summary['sitemaps_processed']++;

        try {
            $xmlBody = $this->fetchSitemapXml($normalizedSitemapUrl, $settings);
            $parsed = $this->parser->parse($xmlBody, (int) $settings['crawl_max_bytes']);
        } catch (RuntimeException $exception) {
            $summary['failed']++;
            $summary['errors'][] = $exception->getMessage();

            return;
        }

        if ($parsed['type'] === 'sitemapindex') {
            foreach ($parsed['items'] as $childItem) {
                if ($summary['sitemaps_processed'] >= self::MAX_CHILD_SITEMAPS) {
                    break;
                }

                if (! $this->isAllowedChildSitemap((string) $childItem['loc'])) {
                    $summary['unsupported']++;

                    continue;
                }

                $this->processSitemap(
                    url: $childItem['loc'],
                    depth: $depth + 1,
                    actor: $actor,
                    settings: $settings,
                    visitedSitemaps: $visitedSitemaps,
                    seenHashes: $seenHashes,
                    summary: $summary,
                    restTitleMap: $restTitleMap,
                    yoastKeywordMap: $yoastKeywordMap,
                    publishedPostsMap: $publishedPostsMap,
                );
            }

            return;
        }

        foreach ($parsed['items'] as $entry) {
            if (($summary['imported'] + $summary['skipped_duplicate']) >= self::MAX_URLS) {
                $summary['errors'][] = 'Batas maksimal '.self::MAX_URLS.' URL per proses import sitemap tercapai.';

                break;
            }

            try {
                $normalizedUrl = $this->normalizer->normalize($entry['loc']);
            } catch (\InvalidArgumentException) {
                $summary['invalid']++;

                continue;
            }

            if (! $this->allowlistService->isHostAllowed($this->normalizer->extractHost($normalizedUrl))) {
                $summary['invalid']++;

                continue;
            }

            if (! $this->isArticleCandidate($normalizedUrl)) {
                $summary['unsupported']++;

                continue;
            }

            $hash = Article::hashNormalizedUrl($normalizedUrl);

            // When WordPress REST API `/wp-json/wp/v2/posts?status=publish` is available,
            // strictly reject any URL that is not a verified published `post` (excludes pages, products, portfolios, drafts).
            if ($publishedPostsMap !== null && ! array_key_exists($hash, $publishedPostsMap)) {
                $summary['unsupported']++;

                continue;
            }

            $existingArticle = ! isset($seenHashes[$hash])
                ? Article::withTrashed()->where('normalized_url_hash', $hash)->first()
                : null;

            if (isset($seenHashes[$hash]) || $existingArticle !== null) {
                if ($existingArticle !== null && ! $existingArticle->trashed()) {
                    $metaUpdate = [];
                    if ($publishedPostsMap !== null && isset($publishedPostsMap[$hash])) {
                        $metaUpdate['wp_post_id'] = $publishedPostsMap[$hash]['wp_post_id'] ?? $existingArticle->wp_post_id;
                        $metaUpdate['wp_post_type'] = 'post';
                        $metaUpdate['wp_post_status'] = 'publish';
                    }
                    if (blank(trim((string) ($existingArticle->title ?? ''))) && isset($restTitleMap[$hash])) {
                        $metaUpdate['title'] = $restTitleMap[$hash];
                    }
                    if ($metaUpdate !== []) {
                        $existingArticle->update($metaUpdate);
                    }

                    if (array_key_exists($hash, $yoastKeywordMap)) {
                        $syncOutcome = $this->focusKeywordSyncService->applyYoastResolution(
                            $existingArticle,
                            $yoastKeywordMap[$hash]
                        );
                        if ($syncOutcome['changed']) {
                            $summary['keywords_synced']++;
                        }
                    }
                }

                $summary['skipped_duplicate']++;

                continue;
            }

            $resolvedTitle = $this->titleResolver->resolveForUrl($entry['loc'], $restTitleMap)['title'];
            $yoastResolution = array_key_exists($hash, $yoastKeywordMap)
                ? $yoastKeywordMap[$hash]
                : $this->yoastResolver->resolveForUrl($entry['loc'], $yoastKeywordMap);
            $yoastKeyword = $yoastResolution['status'] === YoastFocusKeyphraseResolver::STATUS_FOUND
                ? $yoastResolution['keyword']
                : null;
            $resolvedKeyword = $this->focusKeywordSyncService->resolveEffective($yoastKeyword, null);

            Article::query()->create([
                'created_by' => $actor->id,
                'title' => $resolvedTitle,
                'url' => $entry['loc'],
                'normalized_url' => $normalizedUrl,
                'normalized_url_hash' => $hash,
                'wp_post_id' => $publishedPostsMap[$hash]['wp_post_id'] ?? null,
                'wp_post_type' => 'post',
                'wp_post_status' => 'publish',
                'focus_keyword' => $resolvedKeyword['focus_keyword'],
                'focus_keyword_source' => $resolvedKeyword['focus_keyword_source'],
                'yoast_focus_keyword' => $resolvedKeyword['yoast_focus_keyword'],
                'manual_focus_keyword' => null,
                'focus_keyword_synced_at' => $yoastResolution['status'] !== YoastFocusKeyphraseResolver::STATUS_UNAVAILABLE ? now() : null,
                'source' => ArticleSource::Sitemap,
                'is_active' => true,
            ]);

            if ($resolvedKeyword['focus_keyword'] !== null) {
                $summary['keywords_synced']++;
            }

            $seenHashes[$hash] = true;
            $summary['imported']++;
        }
    }

    /**
     * Fetch sitemap XML without allowing unvalidated redirects outside allowlist.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws RuntimeException
     */
    private function fetchSitemapXml(string $url, array $settings): string
    {
        $maxRedirects = (int) $settings['crawl_max_redirects'];
        $timeout = (int) $settings['crawl_timeout'];
        $maxBytes = (int) $settings['crawl_max_bytes'];
        $currentUrl = $url;

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $response = Http::withHeaders([
                'User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0'),
                'Accept' => 'application/xml, text/xml;q=0.9, */*;q=0.1',
            ])
                ->timeout($timeout)
                ->connectTimeout((int) config('seo.crawler.connect_timeout', 5))
                ->withoutRedirecting()
                ->get($currentUrl);

            if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                $location = (string) $response->header('Location');
                if ($location === '' || $hop === $maxRedirects) {
                    throw new RuntimeException('Redirect sitemap tidak valid atau melebihi batas maksimum.');
                }

                try {
                    $nextUrl = $this->normalizer->normalize($location);
                } catch (\InvalidArgumentException $exception) {
                    throw new RuntimeException("URL tujuan redirect sitemap tidak valid: {$exception->getMessage()}");
                }

                if (! $this->allowlistService->isHostAllowed($this->normalizer->extractHost($nextUrl))) {
                    throw new RuntimeException('Redirect sitemap menuju host di luar domain allowlist diblokir.');
                }

                $currentUrl = $nextUrl;

                continue;
            }

            if (! $response->successful()) {
                throw new RuntimeException("Gagal mengambil sitemap (HTTP {$response->status()}).");
            }

            $body = $response->body();

            if (strlen($body) > $maxBytes) {
                throw new RuntimeException('Ukuran body sitemap melebihi batas keamanan maksimal.');
            }

            return $body;
        }

        throw new RuntimeException('Batas redirect sitemap terlampaui.');
    }
}
