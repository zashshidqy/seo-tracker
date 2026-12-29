<?php

namespace App\Services\Platforms;

use App\Enums\ArticleSource;
use App\Enums\WebsitePlatform;
use App\Models\Article;
use App\Models\User;
use App\Models\Website;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Crawler\CrawlerSecurityException;
use App\Services\Seo\Crawler\DestinationValidator;
use App\Services\Seo\Crawler\SafeHttpFetcher;
use App\Services\Seo\Parser\HtmlDocumentParser;
use App\Services\Sitemap\SitemapParser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class GenericWebsiteConnector implements WebsiteConnectorInterface
{
    public const MAX_SITEMAP_PAGES = 200;

    public function __construct(
        private readonly SafeHttpFetcher $httpFetcher,
        private readonly DestinationValidator $destinationValidator,
        private readonly HtmlDocumentParser $htmlParser,
        private readonly SitemapParser $sitemapParser,
        private readonly UrlNormalizer $urlNormalizer,
    ) {}

    public function supports(Website $website): bool
    {
        return $website->platform !== WebsitePlatform::WordPress;
    }

    public function syncWebsite(Website $website, ?User $actor = null): array
    {
        $limitations = [];
        if ($website->platform->requiresJsRenderingNote()) {
            $limitations[] = 'Platform berbasis JavaScript ('.$website->platform->label().') diperiksa melalui HTML respons server; konten yang hanya dirender via JavaScript di browser belum didukung oleh crawler HTML standar.';
        }

        $homeInspection = $this->inspectPage($website->base_url);
        if (! $homeInspection['ok']) {
            $website->update([
                'last_synced_at' => now(),
                'last_sync_status' => 'failed',
                'last_sync_error' => $homeInspection['error'],
            ]);

            return [
                'status' => 'failed',
                'pages_discovered' => 0,
                'articles_synced' => 0,
                'limitations' => $limitations,
                'error' => $homeInspection['error'],
            ];
        }

        if ($homeInspection['js_rendering_warning']) {
            $limitations[] = 'Halaman utama terlihat menggunakan shell Client-Side Rendering (minim konten teks server). Gunakan SSR/pre-render agar metadata & heading terbaca penuh.';
        }

        $discoveredUrls = $this->discoverFromSitemap($website);
        $pagesCount = max(1, count($discoveredUrls));
        $articlesSynced = 0;

        // Register discovered pages/articles cautiously without mislabeling every URL as a blog article.
        foreach (array_slice($discoveredUrls, 0, 50) as $candidateUrl) {
            try {
                $normalized = $this->urlNormalizer->normalize($candidateUrl);
            } catch (InvalidArgumentException) {
                continue;
            }

            $host = strtolower((string) parse_url($normalized, PHP_URL_HOST));
            if ($host !== $website->domain) {
                continue;
            }

            $contentType = $this->classifyUrlContentType($normalized);
            $hash = Article::hashNormalizedUrl($normalized);
            $existing = Article::query()->withTrashed()->where('normalized_url_hash', $hash)->first();

            if ($existing === null) {
                Article::query()->create([
                    'website_id' => $website->id,
                    'created_by' => $actor?->id ?? $website->created_by,
                    'url' => $candidateUrl,
                    'normalized_url' => $normalized,
                    'normalized_url_hash' => $hash,
                    'source' => ArticleSource::Sitemap,
                    'wp_post_type' => $contentType,
                    'wp_post_status' => 'publish',
                    'is_active' => true,
                ]);
                $articlesSynced++;
            } elseif ($existing->website_id === null) {
                $existing->update(['website_id' => $website->id]);
            }
        }

        $activeArticlesCount = Article::query()
            ->where('website_id', $website->id)
            ->where('is_active', true)
            ->count();

        $website->update([
            'last_synced_at' => now(),
            'last_sync_status' => 'completed',
            'last_sync_error' => $limitations !== [] ? implode(' ', $limitations) : null,
            'pages_count' => $pagesCount,
            'articles_count' => $activeArticlesCount,
        ]);

        return [
            'status' => 'completed',
            'pages_discovered' => $pagesCount,
            'articles_synced' => $articlesSynced,
            'limitations' => $limitations,
            'error' => null,
        ];
    }

    public function inspectPage(string $url): array
    {
        $crawl = $this->httpFetcher->fetchHtml($url, respectRobots: true);

        if (! $crawl->successful || $crawl->body === null) {
            return [
                'ok' => false,
                'http_status' => $crawl->httpStatus,
                'final_url' => $crawl->finalUrl ?: $url,
                'title' => null,
                'meta_description' => null,
                'canonical' => null,
                'robots' => null,
                'h1' => [],
                'headings' => [],
                'content_type' => 'unknown',
                'js_rendering_warning' => false,
                'error' => $crawl->errorMessage ?: 'Gagal mengambil halaman publik.',
            ];
        }

        $doc = $this->htmlParser->parseFromCrawlResult($crawl);
        $rawBody = $crawl->body;
        $isArticle = preg_match('/<meta[^>]+property=["\']og:type["\'][^>]+content=["\']article["\']/i', $rawBody) === 1
            || preg_match('/<article\b/i', $rawBody) === 1;
        $jsShellDetected = $doc->wordCount < 35
            && (str_contains($rawBody, 'id="root"')
                || str_contains($rawBody, 'id="__next"')
                || str_contains($rawBody, 'id="app"'));

        $headings = array_map(
            static fn (array $h): array => ['level' => (int) $h['level'], 'text' => (string) $h['text']],
            $doc->headingSequence
        );

        return [
            'ok' => true,
            'http_status' => $doc->httpStatus,
            'final_url' => $doc->finalUrl,
            'title' => $doc->primaryTitle(),
            'meta_description' => $doc->primaryMetaDescription(),
            'canonical' => $doc->primaryCanonical(),
            'robots' => implode(', ', array_unique(array_merge($doc->metaRobots, $doc->xRobotsTags))) ?: null,
            'h1' => $doc->h1,
            'headings' => $headings,
            'content_type' => $isArticle ? 'article' : 'page',
            'js_rendering_warning' => $jsShellDetected,
            'error' => null,
        ];
    }

    /**
     * @return list<string>
     */
    private function discoverFromSitemap(Website $website): array
    {
        $sitemapUrl = trim((string) ($website->sitemap_url ?: rtrim($website->base_url, '/').'/sitemap.xml'));

        try {
            $destination = $this->destinationValidator->validate($sitemapUrl);
            $response = Http::withHeaders([
                'User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0'),
                'Accept' => 'application/xml,text/xml;q=0.9,*/*;q=0.1',
            ])
                ->timeout(8)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withOptions($this->httpFetcher->buildTransportOptions($destination))
                ->get($destination->fetchUrl());

            if (! $response->successful()) {
                return [];
            }

            $parsed = $this->sitemapParser->parse((string) $response->body());
            if ($parsed['type'] === 'urlset') {
                $urls = array_values(array_filter(array_map(
                    static fn (array $item): string => trim((string) ($item['loc'] ?? '')),
                    $parsed['items']
                )));

                return array_slice($urls, 0, self::MAX_SITEMAP_PAGES);
            }
        } catch (CrawlerSecurityException|ConnectionException|InvalidArgumentException) {
            return [];
        }

        return [];
    }

    private function classifyUrlContentType(string $normalizedUrl): string
    {
        $path = strtolower(trim((string) parse_url($normalizedUrl, PHP_URL_PATH), '/'));
        if ($path === '') {
            return 'page';
        }

        foreach (['blog/', 'artikel/', 'article/', 'news/', 'berita/', 'post/', 'posts/', 'insight/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return 'post';
            }
        }

        return 'page';
    }
}
