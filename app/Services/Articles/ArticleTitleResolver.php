<?php

namespace App\Services\Articles;

use App\Models\Article;
use App\Services\Seo\Crawler\CrawlerSecurityException;
use App\Services\Seo\Crawler\DestinationValidator;
use App\Services\Seo\Crawler\SafeHttpFetcher;
use App\Services\Seo\Parser\HtmlDocumentParser;
use App\Services\Seo\Parser\ParsedHtmlDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class ArticleTitleResolver
{
    public const MAX_TITLE_LENGTH = 500;

    public function __construct(
        private readonly DestinationValidator $destinationValidator,
        private readonly SafeHttpFetcher $httpFetcher,
        private readonly HtmlDocumentParser $htmlParser,
        private readonly UrlNormalizer $urlNormalizer,
    ) {}

    /**
     * Resolve an article's authentic title using strict priority:
     * 1. WordPress REST API `title.rendered` (from pre-fetched map or per-slug query)
     * 2. HTML `<title>`
     * 3. Open Graph `og:title`
     * 4. First `<h1>` heading
     *
     * Never falls back to URL or slug when no authentic title can be resolved.
     *
     * @param  array<string, string>  $prefetchedRestMap  Map of normalized_url_hash => cleaned title
     * @return array{title: ?string, source: ?string, reason: ?string}
     */
    public function resolveForUrl(string $url, array $prefetchedRestMap = []): array
    {
        try {
            $normalizedUrl = $this->urlNormalizer->normalize($url);
            $hash = Article::hashNormalizedUrl($normalizedUrl);
        } catch (InvalidArgumentException $exception) {
            return ['title' => null, 'source' => null, 'reason' => $exception->getMessage()];
        }

        // Priority 1a: Pre-fetched WordPress REST API title map
        if (isset($prefetchedRestMap[$hash]) && $prefetchedRestMap[$hash] !== '') {
            return ['title' => $prefetchedRestMap[$hash], 'source' => 'wp_rest_api', 'reason' => null];
        }

        // Priority 1b: Direct WordPress REST API per-slug lookup
        $wpRestTitle = $this->fetchWordPressRestTitleBySlug($url, $hash);
        if ($wpRestTitle !== null) {
            return ['title' => $wpRestTitle, 'source' => 'wp_rest_api', 'reason' => null];
        }

        // Priority 2-4: Safe SSRF-protected HTML fetch -> <title> -> og:title -> <h1>
        $crawl = $this->httpFetcher->fetchHtml($url);
        if (! $crawl->successful || blank($crawl->body)) {
            return [
                'title' => null,
                'source' => null,
                'reason' => $crawl->errorCode ? "{$crawl->errorCode}: {$crawl->errorMessage}" : 'Gagal mengambil HTML artikel.',
            ];
        }

        $parsed = $this->htmlParser->parseFromCrawlResult($crawl);
        $resolved = $this->resolveFromParsedDocument($parsed);

        if ($resolved['title'] === null) {
            return ['title' => null, 'source' => null, 'reason' => 'Tidak ditemukan title, og:title, atau H1 pada HTML.'];
        }

        return ['title' => $resolved['title'], 'source' => $resolved['source'], 'reason' => null];
    }

    /**
     * Resolve title from an already-parsed HTML document using priority:
     * HTML <title> -> Open Graph og:title -> first <h1>.
     *
     * @return array{title: ?string, source: ?string}
     */
    public function resolveFromParsedDocument(ParsedHtmlDocument $parsed): array
    {
        $htmlTitle = $this->cleanTitle($parsed->primaryTitle());
        if ($htmlTitle !== null) {
            return ['title' => $htmlTitle, 'source' => 'html_title'];
        }

        $ogTitle = $this->cleanTitle($parsed->openGraph['title'] ?? null);
        if ($ogTitle !== null) {
            return ['title' => $ogTitle, 'source' => 'og_title'];
        }

        $h1Title = $this->cleanTitle($parsed->h1[0] ?? null);
        if ($h1Title !== null) {
            return ['title' => $h1Title, 'source' => 'h1'];
        }

        return ['title' => null, 'source' => null];
    }

    /**
     * Bulk pre-fetch WordPress REST API titles (`posts` and `pages`) for a given site origin
     * so sitemap imports and backfills resolve dozens of articles in 1-2 fast requests.
     *
     * @return array<string, string> Map of normalized_url_hash => cleaned title
     */
    public function fetchWordPressRestTitleMap(string $sampleUrl, int $maxPagesPerType = 3): array
    {
        $origin = $this->extractOrigin($sampleUrl);
        if ($origin === null) {
            return [];
        }

        $map = [];
        $userAgent = (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0');

        foreach (['posts'] as $postType) {
            for ($page = 1; $page <= $maxPagesPerType; $page++) {
                $endpoint = "{$origin}/wp-json/wp/v2/{$postType}?per_page=100&page={$page}&status=publish&_fields=link,title";

                try {
                    $destination = $this->destinationValidator->validate($endpoint);
                } catch (CrawlerSecurityException) {
                    return $map;
                }

                try {
                    $response = Http::withHeaders([
                        'User-Agent' => $userAgent,
                        'Accept' => 'application/json',
                    ])
                        ->timeout(8)
                        ->connectTimeout(5)
                        ->withoutRedirecting()
                        ->withOptions($this->httpFetcher->buildTransportOptions($destination))
                        ->get($destination->fetchUrl());
                } catch (ConnectionException) {
                    break;
                }

                if (! $response->successful()) {
                    break;
                }

                $items = $response->json();
                if (! is_array($items) || $items === []) {
                    break;
                }

                foreach ($items as $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $link = trim((string) ($item['link'] ?? ''));
                    $rendered = $this->cleanTitle(is_array($item['title'] ?? null) ? ($item['title']['rendered'] ?? null) : null);

                    if ($link === '' || $rendered === null) {
                        continue;
                    }

                    try {
                        $hash = Article::hashNormalizedUrl($this->urlNormalizer->normalize($link));
                        $map[$hash] = $rendered;
                    } catch (InvalidArgumentException) {
                        continue;
                    }
                }

                $totalPages = (int) $response->header('X-WP-TotalPages', '1');
                if ($page >= $totalPages || count($items) < 100) {
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Strip HTML tags, decode HTML entities (e.g. &#8211;, &amp;), normalize whitespace, and enforce DB length.
     */
    public function cleanTitle(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        // First strip tags, then decode entities, then strip again in case entities encoded tags.
        $noTags = strip_tags($raw);
        $decoded = html_entity_decode($noTags, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = strip_tags($decoded);
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;
        $clean = trim($clean);

        if ($clean === '') {
            return null;
        }

        if (mb_strlen($clean) > self::MAX_TITLE_LENGTH) {
            $clean = rtrim(mb_substr($clean, 0, self::MAX_TITLE_LENGTH));
        }

        return $clean !== '' ? $clean : null;
    }

    private function fetchWordPressRestTitleBySlug(string $url, string $expectedHash): ?string
    {
        $origin = $this->extractOrigin($url);
        $slug = $this->extractSlug($url);

        if ($origin === null || $slug === null) {
            return null;
        }

        $userAgent = (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0');

        foreach (['posts'] as $postType) {
            $endpoint = "{$origin}/wp-json/wp/v2/{$postType}?slug=".rawurlencode($slug).'&status=publish&_fields=link,slug,title';

            try {
                $destination = $this->destinationValidator->validate($endpoint);
            } catch (CrawlerSecurityException) {
                return null;
            }

            try {
                $response = Http::withHeaders([
                    'User-Agent' => $userAgent,
                    'Accept' => 'application/json',
                ])
                    ->timeout(8)
                    ->connectTimeout(5)
                    ->withoutRedirecting()
                    ->withOptions($this->httpFetcher->buildTransportOptions($destination))
                    ->get($destination->fetchUrl());
            } catch (ConnectionException) {
                return null;
            }

            if (! $response->successful()) {
                continue;
            }

            $items = $response->json();
            if (! is_array($items) || $items === []) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $link = trim((string) ($item['link'] ?? ''));
                $rendered = $this->cleanTitle(is_array($item['title'] ?? null) ? ($item['title']['rendered'] ?? null) : null);

                if ($rendered === null) {
                    continue;
                }

                if ($link !== '') {
                    try {
                        $itemHash = Article::hashNormalizedUrl($this->urlNormalizer->normalize($link));
                        if ($itemHash === $expectedHash) {
                            return $rendered;
                        }
                    } catch (InvalidArgumentException) {
                        // Fall through to slug match check below
                    }
                }

                if (isset($item['slug']) && strtolower((string) $item['slug']) === strtolower($slug)) {
                    return $rendered;
                }
            }
        }

        return null;
    }

    private function extractOrigin(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower(rtrim((string) $parts['host'], '.'));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return "{$scheme}://{$host}{$port}";
    }

    private function extractSlug(string $url): ?string
    {
        $path = trim((string) (parse_url($url, PHP_URL_PATH) ?? ''), '/');
        if ($path === '') {
            return null;
        }

        $segments = array_values(array_filter(explode('/', $path), static fn (string $s): bool => $s !== ''));
        $last = $segments !== [] ? (string) end($segments) : '';

        return $last !== '' ? rawurldecode($last) : null;
    }
}
