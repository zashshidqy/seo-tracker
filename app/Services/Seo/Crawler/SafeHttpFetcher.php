<?php

namespace App\Services\Seo\Crawler;

use App\Services\Settings\ApplicationSettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SafeHttpFetcher
{
    /**
     * Only HTML / XHTML MIME types are accepted for SEO audit parsing.
     *
     * @var list<string>
     */
    private const ALLOWED_CONTENT_TYPES = [
        'text/html',
        'application/xhtml+xml',
    ];

    public function __construct(
        private readonly DestinationValidator $destinationValidator,
        private readonly RobotsPolicyService $robotsPolicy,
        private readonly ApplicationSettingsService $settingsService,
    ) {}

    public function fetchHtml(string $url, bool $respectRobots = true): CrawlResult
    {
        $settings = $this->settingsService->all();
        $maxRedirects = max(0, (int) ($settings['crawl_max_redirects'] ?? config('seo.crawler.max_redirects', 5)));
        $timeout = (int) $settings['crawl_timeout'];
        $maxBytes = (int) $settings['crawl_max_bytes'];
        $connectTimeout = (int) config('seo.crawler.connect_timeout', 5);
        $userAgent = (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0');

        $currentUrl = $url;
        $redirectChain = [];
        /** @var array<string, true> $visitedUrls */
        $visitedUrls = [];

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            try {
                $destination = $this->destinationValidator->validate($currentUrl);
            } catch (CrawlerSecurityException $exception) {
                return CrawlResult::failed(
                    errorCode: $exception->errorCode,
                    errorMessage: $exception->getMessage(),
                    finalUrl: $currentUrl,
                    redirectChain: $redirectChain,
                );
            }

            $wireUrl = $destination->fetchUrl();

            if (isset($visitedUrls[$wireUrl])) {
                $loopChain = [...$redirectChain, $wireUrl];

                return CrawlResult::failed(
                    errorCode: 'REDIRECT_LOOP_DETECTED',
                    errorMessage: 'Terdeteksi redirect loop: '.$this->formatSafeChain($loopChain),
                    finalUrl: $wireUrl,
                    redirectChain: $redirectChain,
                );
            }

            $visitedUrls[$wireUrl] = true;

            if ($respectRobots && config('seo.crawler.respect_robots', true)) {
                $robotsAllowed = $this->checkRobotsAllowed($destination, $userAgent, $timeout, $connectTimeout);
                if (! $robotsAllowed) {
                    return CrawlResult::blocked(
                        errorCode: 'ROBOTS_BLOCKED',
                        errorMessage: 'Halaman diblokir oleh aturan robots.txt situs target.',
                        finalUrl: $wireUrl,
                    );
                }
            }

            try {
                $response = Http::withHeaders([
                    'User-Agent' => $userAgent,
                    'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.1',
                ])
                    ->timeout($timeout)
                    ->connectTimeout($connectTimeout)
                    ->withoutRedirecting()
                    ->withOptions($this->buildTransportOptions($destination))
                    ->get($wireUrl);
            } catch (ConnectionException) {
                return CrawlResult::failed(
                    errorCode: 'CRAWL_TIMEOUT',
                    errorMessage: 'Permintaan HTTP melebihi batas waktu atau koneksi gagal.',
                    finalUrl: $wireUrl,
                    redirectChain: $redirectChain,
                );
            }

            $status = $response->status();

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = trim((string) $response->header('Location'));

                if ($location === '') {
                    return CrawlResult::failed(
                        errorCode: 'INVALID_REDIRECT',
                        errorMessage: 'Respons redirect tidak menyertakan header Location.',
                        httpStatus: $status,
                        finalUrl: $wireUrl,
                        redirectChain: $redirectChain,
                    );
                }

                $nextUrl = $this->resolveRedirectUrl($destination, $location);
                $redirectChain[] = $wireUrl;

                // Validate next hop immediately so loops and unsafe redirects are caught before incrementing past limit.
                try {
                    $nextDestination = $this->destinationValidator->validate($nextUrl);
                } catch (CrawlerSecurityException $exception) {
                    return CrawlResult::failed(
                        errorCode: $exception->errorCode,
                        errorMessage: $exception->getMessage(),
                        httpStatus: $status,
                        finalUrl: $nextUrl,
                        redirectChain: $redirectChain,
                    );
                }

                $nextWireUrl = $nextDestination->fetchUrl();

                if (isset($visitedUrls[$nextWireUrl])) {
                    $loopChain = [...$redirectChain, $nextWireUrl];

                    return CrawlResult::failed(
                        errorCode: 'REDIRECT_LOOP_DETECTED',
                        errorMessage: 'Terdeteksi redirect loop: '.$this->formatSafeChain($loopChain),
                        httpStatus: $status,
                        finalUrl: $nextWireUrl,
                        redirectChain: $redirectChain,
                    );
                }

                if ($hop >= $maxRedirects) {
                    $fullChain = [...$redirectChain, $nextWireUrl];

                    return CrawlResult::failed(
                        errorCode: 'MAX_REDIRECTS_EXCEEDED',
                        errorMessage: "Jumlah redirect melebihi batas maksimal ({$maxRedirects}). Rantai: ".$this->formatSafeChain($fullChain),
                        httpStatus: $status,
                        finalUrl: $wireUrl,
                        redirectChain: $redirectChain,
                    );
                }

                $currentUrl = $nextWireUrl;

                continue;
            }

            $contentLengthHeader = $response->header('Content-Length');
            if ($contentLengthHeader !== '' && ctype_digit($contentLengthHeader) && (int) $contentLengthHeader > $maxBytes) {
                return CrawlResult::failed(
                    errorCode: 'RESPONSE_TOO_LARGE',
                    errorMessage: 'Ukuran halaman melebihi batas maksimal yang diizinkan.',
                    httpStatus: $status,
                    finalUrl: $wireUrl,
                    contentType: $response->header('Content-Type') ?: null,
                    redirectChain: $redirectChain,
                );
            }

            $rawContentType = (string) $response->header('Content-Type');
            $mimeType = strtolower(trim(explode(';', $rawContentType)[0]));

            if ($mimeType === '' || ! in_array($mimeType, self::ALLOWED_CONTENT_TYPES, true)) {
                return CrawlResult::failed(
                    errorCode: 'UNSUPPORTED_CONTENT_TYPE',
                    errorMessage: "Tipe konten tidak didukung untuk audit HTML: {$mimeType}.",
                    httpStatus: $status,
                    finalUrl: $wireUrl,
                    contentType: $rawContentType ?: null,
                    redirectChain: $redirectChain,
                );
            }

            $body = $response->body();

            if (strlen($body) > $maxBytes) {
                return CrawlResult::failed(
                    errorCode: 'RESPONSE_TOO_LARGE',
                    errorMessage: 'Ukuran body halaman melebihi batas maksimal yang diizinkan.',
                    httpStatus: $status,
                    finalUrl: $wireUrl,
                    contentType: $rawContentType ?: null,
                    redirectChain: $redirectChain,
                );
            }

            $xRobotsTags = $this->extractXRobotsTags($response->headers());

            return new CrawlResult(
                successful: true,
                blocked: false,
                httpStatus: $status,
                finalUrl: $wireUrl,
                contentType: $rawContentType ?: null,
                body: $body,
                redirectChain: $redirectChain,
                xRobotsTags: $xRobotsTags,
                pinnedIp: $destination->pinnedIp,
            );
        }

        return CrawlResult::failed(
            errorCode: 'MAX_REDIRECTS_EXCEEDED',
            errorMessage: 'Batas redirect crawler terlampaui.',
            finalUrl: $currentUrl,
            redirectChain: $redirectChain,
        );
    }

    /**
     * Build cURL transport options pinning DNS resolution to the pre-validated public IP.
     *
     * @return array<string, mixed>
     */
    public function buildTransportOptions(ValidatedDestination $destination): array
    {
        if (! defined('CURLOPT_RESOLVE')) {
            return [];
        }

        return [
            'curl' => [
                CURLOPT_RESOLVE => [$destination->curlResolveEntry()],
            ],
        ];
    }

    private function checkRobotsAllowed(
        ValidatedDestination $destination,
        string $userAgent,
        int $timeout,
        int $connectTimeout
    ): bool {
        $portSegment = (($destination->scheme === 'https' && $destination->port === 443)
            || ($destination->scheme === 'http' && $destination->port === 80))
            ? ''
            : ':'.$destination->port;

        $robotsUrl = "{$destination->scheme}://{$destination->host}{$portSegment}/robots.txt";
        $cacheKey = 'seo_robots_txt:'.hash('sha256', $robotsUrl);

        $robotsTxt = Cache::remember($cacheKey, now()->addMinutes(10), function () use ($robotsUrl, $destination, $userAgent, $timeout, $connectTimeout): string {
            try {
                $response = Http::withHeaders(['User-Agent' => $userAgent])
                    ->timeout(min($timeout, 10))
                    ->connectTimeout($connectTimeout)
                    ->withoutRedirecting()
                    ->withOptions($this->buildTransportOptions($destination))
                    ->get($robotsUrl);

                if (! $response->successful()) {
                    return '';
                }

                return substr($response->body(), 0, 524_288);
            } catch (ConnectionException) {
                return '';
            }
        });

        if ($robotsTxt === '') {
            return true;
        }

        $parts = parse_url($destination->fetchUrl());
        $path = (string) ($parts['path'] ?? '/');
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';

        return $this->robotsPolicy->isAllowed($robotsTxt, $path.$query, $userAgent);
    }

    private function resolveRedirectUrl(ValidatedDestination $current, string $location): string
    {
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }

        if (str_starts_with($location, '//')) {
            return "{$current->scheme}:{$location}";
        }

        $portSegment = (($current->scheme === 'https' && $current->port === 443)
            || ($current->scheme === 'http' && $current->port === 80))
            ? ''
            : ':'.$current->port;

        $origin = "{$current->scheme}://{$current->host}{$portSegment}";

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $currentPath = (string) (parse_url($current->fetchUrl(), PHP_URL_PATH) ?? '/');
        $baseDir = str_ends_with($currentPath, '/')
            ? rtrim($currentPath, '/')
            : rtrim(dirname($currentPath), '/');

        return $origin.($baseDir !== '' ? $baseDir : '').'/'.$location;
    }

    /**
     * Format a safe, query-stripped summary of a redirect chain for error reporting.
     *
     * @param  list<string>  $chain
     */
    private function formatSafeChain(array $chain): string
    {
        $sanitized = array_map(static function (string $url): string {
            $parts = parse_url($url);
            if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
                return '[invalid-url]';
            }

            $port = isset($parts['port']) ? ':'.$parts['port'] : '';
            $path = $parts['path'] ?? '/';

            return "{$parts['scheme']}://{$parts['host']}{$port}{$path}";
        }, array_slice($chain, 0, 8));

        return implode(' -> ', $sanitized);
    }

    /**
     * @param  array<string, list<string>|string>  $headers
     * @return list<string>
     */
    private function extractXRobotsTags(array $headers): array
    {
        $tags = [];

        foreach ($headers as $name => $values) {
            if (strtolower((string) $name) !== 'x-robots-tag') {
                continue;
            }

            foreach ((array) $values as $val) {
                $trimmed = trim((string) $val);
                if ($trimmed !== '') {
                    $tags[] = $trimmed;
                }
            }
        }

        return $tags;
    }
}
