<?php

namespace App\Services\WordPress;

use App\Models\Article;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Crawler\CrawlerSecurityException;
use App\Services\Seo\Crawler\DestinationValidator;
use App\Services\Seo\Crawler\SafeHttpFetcher;
use App\Services\Seo\Crawler\ValidatedDestination;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class YoastFocusKeyphraseResolver
{
    public const MAX_KEYWORD_LENGTH = 255;

    public const STATUS_FOUND = 'found';

    public const STATUS_EMPTY = 'empty';

    public const STATUS_UNAVAILABLE = 'unavailable';

    public function __construct(
        private readonly DestinationValidator $destinationValidator,
        private readonly SafeHttpFetcher $httpFetcher,
        private readonly UrlNormalizer $urlNormalizer,
    ) {}

    /**
     * Resolve Yoast SEO Focus Keyphrase for a single WordPress URL.
     * Uses pre-fetched REST map first, then falls back to per-slug REST lookup on posts/pages.
     *
     * @param  array<string, array{keyword: ?string, status: string, source_endpoint: ?string, reason: ?string}>  $prefetchedMap
     * @return array{keyword: ?string, status: string, source_endpoint: ?string, reason: ?string}
     */
    public function resolveForUrl(string $url, array $prefetchedMap = []): array
    {
        try {
            $normalizedUrl = $this->urlNormalizer->normalize($url);
            $hash = Article::hashNormalizedUrl($normalizedUrl);
        } catch (InvalidArgumentException $exception) {
            return [
                'keyword' => null,
                'status' => self::STATUS_UNAVAILABLE,
                'source_endpoint' => null,
                'reason' => $exception->getMessage(),
            ];
        }

        if (array_key_exists($hash, $prefetchedMap)) {
            return $prefetchedMap[$hash];
        }

        return $this->fetchBySlug($url, $hash);
    }

    /**
     * Bulk pre-fetch Yoast Focus Keyphrase metadata across WordPress REST API (`posts`, `status=publish` ONLY).
     *
     * @return array<string, array{keyword: ?string, status: string, source_endpoint: ?string, reason: ?string}>
     */
    public function fetchFocusKeyphraseMap(string $sampleUrl, int $maxPagesPerType = 5): array
    {
        $origin = $this->extractOrigin($sampleUrl);
        if ($origin === null) {
            return [];
        }

        $map = [];
        $fields = $this->restFieldsQueryParam();
        $contextQuery = $this->contextQuerySegment();

        foreach (['posts'] as $postType) {
            for ($page = 1; $page <= $maxPagesPerType; $page++) {
                $endpoint = "{$origin}/wp-json/wp/v2/{$postType}?per_page=100&page={$page}&status=publish{$contextQuery}&_fields={$fields}";

                try {
                    $destination = $this->destinationValidator->validate($endpoint);
                } catch (CrawlerSecurityException $exception) {
                    Log::warning('Yoast REST API request blocked by destination validator.', [
                        'post_type' => $postType,
                        'error_code' => $exception->errorCode,
                    ]);

                    return $map;
                }

                try {
                    $response = $this->buildClient($destination)->get($destination->fetchUrl());
                } catch (ConnectionException) {
                    Log::warning('Yoast REST API connection failed during bulk fetch.', [
                        'origin' => $origin,
                        'post_type' => $postType,
                        'page' => $page,
                    ]);
                    break;
                }

                if (! $response->successful()) {
                    Log::info('Yoast REST API bulk fetch returned non-success status.', [
                        'origin' => $origin,
                        'post_type' => $postType,
                        'page' => $page,
                        'http_status' => $response->status(),
                    ]);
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
                    if ($link === '') {
                        continue;
                    }

                    try {
                        $hash = Article::hashNormalizedUrl($this->urlNormalizer->normalize($link));
                    } catch (InvalidArgumentException) {
                        continue;
                    }

                    $extracted = $this->extractKeyphraseFromItem($item);
                    $map[$hash] = [
                        'keyword' => $extracted['keyword'],
                        'status' => $extracted['status'],
                        'source_endpoint' => $postType,
                        'reason' => $extracted['reason'],
                    ];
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
     * Extract authentic Yoast SEO Focus Keyphrase from a WordPress REST post/page item.
     * Never fabricates keywords from WordPress tags, JSON-LD `schema.keywords`, or page titles.
     *
     * @param  array<string, mixed>  $item
     * @return array{keyword: ?string, status: string, reason: ?string}
     */
    public function extractKeyphraseFromItem(array $item): array
    {
        $customField = $this->configuredFocusField();

        // Priority 1: Dedicated custom REST field registered on WordPress (default: `yoast_focuskw`)
        if ($customField !== '' && array_key_exists($customField, $item)) {
            $raw = $item[$customField];
            if ($raw === null) {
                return [
                    'keyword' => null,
                    'status' => self::STATUS_UNAVAILABLE,
                    'reason' => "Field REST '{$customField}' bernilai null (kemungkinan membutuhkan autentikasi WordPress Application Password).",
                ];
            }

            if (is_string($raw)) {
                $clean = $this->cleanKeyword($raw);

                return [
                    'keyword' => $clean,
                    'status' => $clean !== null ? self::STATUS_FOUND : self::STATUS_EMPTY,
                    'reason' => $clean !== null ? null : 'Focus Keyphrase Yoast pada WordPress masih kosong.',
                ];
            }
        }

        // Priority 2: Registered WordPress post meta `_yoast_wpseo_focuskw` exposed via `register_post_meta`
        if (isset($item['meta']) && is_array($item['meta']) && array_key_exists('_yoast_wpseo_focuskw', $item['meta'])) {
            $raw = $item['meta']['_yoast_wpseo_focuskw'];
            if (is_string($raw)) {
                $clean = $this->cleanKeyword($raw);

                return [
                    'keyword' => $clean,
                    'status' => $clean !== null ? self::STATUS_FOUND : self::STATUS_EMPTY,
                    'reason' => $clean !== null ? null : 'Meta _yoast_wpseo_focuskw pada WordPress masih kosong.',
                ];
            }
        }

        // Priority 3: Explicit Yoast REST extension fields (`yoast_meta.focuskw` or `yoast_head_json.focuskw`)
        foreach ([['yoast_meta', 'focuskw'], ['yoast_head_json', 'focuskw']] as [$containerKey, $fieldKey]) {
            if (
                isset($item[$containerKey])
                && is_array($item[$containerKey])
                && array_key_exists($fieldKey, $item[$containerKey])
                && is_string($item[$containerKey][$fieldKey])
            ) {
                $clean = $this->cleanKeyword($item[$containerKey][$fieldKey]);

                return [
                    'keyword' => $clean,
                    'status' => $clean !== null ? self::STATUS_FOUND : self::STATUS_EMPTY,
                    'reason' => $clean !== null ? null : 'Focus Keyphrase Yoast masih kosong.',
                ];
            }
        }

        return [
            'keyword' => null,
            'status' => self::STATUS_UNAVAILABLE,
            'reason' => 'WordPress REST API tidak mengekspos field Focus Keyphrase Yoast. Daftarkan REST field aman sesuai docs/YOAST_SEO_INTEGRATION.md.',
        ];
    }

    public function cleanKeyword(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $noTags = strip_tags($raw);
        $decoded = html_entity_decode($noTags, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = strip_tags($decoded);
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;
        $clean = trim($clean);

        if ($clean === '') {
            return null;
        }

        if (mb_strlen($clean) > self::MAX_KEYWORD_LENGTH) {
            $clean = rtrim(mb_substr($clean, 0, self::MAX_KEYWORD_LENGTH));
        }

        return $clean !== '' ? $clean : null;
    }

    public function configuredFocusField(): string
    {
        $field = trim((string) config('seo.wordpress.yoast_focus_field', 'yoast_focuskw'));

        return preg_match('/^[a-zA-Z0-9_]+$/', $field) === 1 ? $field : 'yoast_focuskw';
    }

    /**
     * @return array{keyword: ?string, status: string, source_endpoint: ?string, reason: ?string}
     */
    private function fetchBySlug(string $url, string $expectedHash): array
    {
        $origin = $this->extractOrigin($url);
        $slug = $this->extractSlug($url);

        if ($origin === null || $slug === null) {
            return [
                'keyword' => null,
                'status' => self::STATUS_UNAVAILABLE,
                'source_endpoint' => null,
                'reason' => 'URL tidak memiliki origin atau slug WordPress yang valid.',
            ];
        }

        $fields = $this->restFieldsQueryParam();
        $contextQuery = $this->contextQuerySegment();
        $lastReason = 'Artikel tidak ditemukan pada WordPress REST API (post type: post, status: publish).';

        foreach (['posts'] as $postType) {
            $endpoint = "{$origin}/wp-json/wp/v2/{$postType}?slug=".rawurlencode($slug)."&status=publish{$contextQuery}&_fields={$fields}";

            try {
                $destination = $this->destinationValidator->validate($endpoint);
            } catch (CrawlerSecurityException $exception) {
                return [
                    'keyword' => null,
                    'status' => self::STATUS_UNAVAILABLE,
                    'source_endpoint' => null,
                    'reason' => "Permintaan REST API diblokir ({$exception->errorCode}).",
                ];
            }

            try {
                $response = $this->buildClient($destination)->get($destination->fetchUrl());
            } catch (ConnectionException) {
                Log::warning('Yoast REST API slug lookup timed out or failed to connect.', [
                    'origin' => $origin,
                    'post_type' => $postType,
                ]);

                return [
                    'keyword' => null,
                    'status' => self::STATUS_UNAVAILABLE,
                    'source_endpoint' => $postType,
                    'reason' => 'Koneksi ke WordPress REST API gagal atau timeout.',
                ];
            }

            if (! $response->successful()) {
                $lastReason = "WordPress REST API mengembalikan HTTP {$response->status()}.";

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

                $matched = false;
                $link = trim((string) ($item['link'] ?? ''));

                if ($link !== '') {
                    try {
                        $itemHash = Article::hashNormalizedUrl($this->urlNormalizer->normalize($link));
                        if ($itemHash === $expectedHash) {
                            $matched = true;
                        }
                    } catch (InvalidArgumentException) {
                        // Fall through to slug comparison
                    }
                }

                if (! $matched && isset($item['slug']) && strtolower((string) $item['slug']) === strtolower($slug)) {
                    $matched = true;
                }

                if (! $matched) {
                    continue;
                }

                $extracted = $this->extractKeyphraseFromItem($item);

                return [
                    'keyword' => $extracted['keyword'],
                    'status' => $extracted['status'],
                    'source_endpoint' => $postType,
                    'reason' => $extracted['reason'],
                ];
            }
        }

        return [
            'keyword' => null,
            'status' => self::STATUS_UNAVAILABLE,
            'source_endpoint' => null,
            'reason' => $lastReason,
        ];
    }

    private function buildClient(ValidatedDestination $destination): PendingRequest
    {
        $headers = [
            'User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0'),
            'Accept' => 'application/json',
        ];

        $authenticated = $this->hasRestCredentials();
        if ($authenticated) {
            $headers['Cache-Control'] = 'no-cache';
        }

        $client = Http::withHeaders($headers)
            ->timeout(8)
            ->connectTimeout(5)
            ->withoutRedirecting()
            ->withOptions($this->httpFetcher->buildTransportOptions($destination));

        if ($authenticated) {
            $client = $client->withBasicAuth(
                trim((string) config('seo.wordpress.rest_username', '')),
                trim((string) config('seo.wordpress.rest_app_password', '')),
            );
        }

        return $client;
    }

    private function hasRestCredentials(): bool
    {
        return trim((string) config('seo.wordpress.rest_username', '')) !== ''
            && trim((string) config('seo.wordpress.rest_app_password', '')) !== '';
    }

    private function contextQuerySegment(): string
    {
        return $this->hasRestCredentials() ? '&context=edit' : '';
    }

    private function restFieldsQueryParam(): string
    {
        $fields = array_values(array_unique([
            'link',
            'slug',
            'meta',
            'yoast_meta',
            'yoast_head_json',
            $this->configuredFocusField(),
        ]));

        return implode(',', $fields);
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
