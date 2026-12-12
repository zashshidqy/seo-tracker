<?php

namespace App\Services\Serp\Providers;

use App\Services\Serp\SerpOrganicResult;
use App\Services\Serp\SerpProviderException;
use App\Services\Serp\SerpRankProviderInterface;
use App\Services\Serp\SerpSearchRequest;
use App\Services\Serp\SerpSearchResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * SerpApi Google Search driver (optional alternative behind SerpRankProviderInterface).
 *
 * Uses country-level Indonesia (gl=id, hl=id, google_domain=google.co.id, location=Indonesia).
 * Never defaults to Jakarta.
 */
class SerpApiSerpProvider implements SerpRankProviderInterface
{
    public function name(): string
    {
        return 'serpapi';
    }

    public function displayName(): string
    {
        return 'SerpApi (Google Organic)';
    }

    public function isConfigured(): bool
    {
        return trim((string) config('seo.serp.providers.serpapi.api_key', '')) !== '';
    }

    public function supportsIndonesiaNationwide(): bool
    {
        return true;
    }

    public function indonesiaLocationCode(): ?int
    {
        return null;
    }

    public function estimatedCostPerRequestUsd(int $depth = 30): float
    {
        return (float) config('seo.serp.providers.serpapi.cost_per_request_usd_depth_30', 0.0250);
    }

    public function fetchOrganicResults(SerpSearchRequest $request): SerpSearchResponse
    {
        if (! $this->isConfigured()) {
            throw new SerpProviderException(
                errorCode: 'SERP_PROVIDER_UNCONFIGURED',
                safeMessage: 'Provider SERP (SerpApi) belum dikonfigurasi. Lengkapi SERPAPI_API_KEY pada konfigurasi server.',
                retryable: false,
            );
        }

        $baseUrl = rtrim((string) config('seo.serp.providers.serpapi.base_url', 'https://serpapi.com'), '/');
        $apiKey = (string) config('seo.serp.providers.serpapi.api_key', '');
        $timeout = max(5, (int) config('seo.serp.timeout_seconds', 30));
        $depth = min(max($request->depth, 10), 100);

        $queryParams = [
            'engine' => 'google',
            'q' => $request->keyword,
            'gl' => strtolower($request->countryCode),
            'hl' => strtolower($request->languageCode),
            'google_domain' => (string) config('seo.serp.providers.serpapi.google_domain', 'google.co.id'),
            'location' => (string) config('seo.serp.providers.serpapi.location', 'Indonesia'),
            'device' => $request->device->value,
            'num' => $depth,
            'api_key' => $apiKey,
        ];

        try {
            $response = Http::acceptJson()
                ->timeout($timeout)
                ->get($baseUrl.'/search.json', $queryParams);
        } catch (ConnectionException $e) {
            throw new SerpProviderException(
                errorCode: 'SERP_NETWORK_TIMEOUT',
                safeMessage: 'Koneksi ke SerpApi timeout atau terputus. Coba ulangi beberapa saat lagi.',
                retryable: true,
                previous: $e,
            );
        }

        $this->assertHttpOk($response);

        $body = $response->json();
        if (! is_array($body)) {
            throw new SerpProviderException(
                errorCode: 'SERP_INVALID_RESPONSE',
                safeMessage: 'Respons API SerpApi tidak valid.',
                retryable: true,
            );
        }

        if (isset($body['error']) && is_string($body['error']) && trim($body['error']) !== '') {
            $safeError = $this->redactSecrets($body['error'], $apiKey);
            throw new SerpProviderException(
                errorCode: 'SERP_PROVIDER_ERROR',
                safeMessage: 'SerpApi mengembalikan kesalahan: '.mb_substr($safeError, 0, 200),
                retryable: false,
            );
        }

        $items = is_array($body['organic_results'] ?? null) ? $body['organic_results'] : [];
        $organicResults = [];
        $counter = 0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $url = trim((string) ($item['link'] ?? ''));
            if ($url === '') {
                continue;
            }

            $counter++;
            $position = isset($item['position']) && is_numeric($item['position'])
                ? (int) $item['position']
                : $counter;

            if ($position < 1) {
                continue;
            }

            $host = parse_url($url, PHP_URL_HOST);

            $organicResults[] = new SerpOrganicResult(
                position: $position,
                url: $url,
                title: trim((string) ($item['title'] ?? '')),
                domain: is_string($host) ? strtolower(trim($host)) : null,
            );
        }

        $requestId = isset($body['search_metadata']['id']) && is_string($body['search_metadata']['id'])
            ? trim($body['search_metadata']['id'])
            : null;

        return new SerpSearchResponse(
            provider: $this->name(),
            providerRequestId: $requestId,
            countryCode: strtoupper($request->countryCode),
            locationName: $request->locationName,
            locationCode: null,
            languageCode: strtolower($request->languageCode),
            device: $request->device,
            depth: $depth,
            organicResults: $organicResults,
            costUsd: $this->estimatedCostPerRequestUsd($depth),
            totalOrganicReturned: count($organicResults),
        );
    }

    private function assertHttpOk(Response $response): void
    {
        $status = $response->status();
        if ($status >= 200 && $status < 300) {
            return;
        }

        if ($status === 429) {
            throw new SerpProviderException(
                errorCode: 'SERP_RATE_LIMITED',
                safeMessage: 'Batas rate limit SerpApi tercapai (HTTP 429). Sistem akan menjadwalkan ulang secara aman.',
                retryable: true,
                rateLimited: true,
            );
        }

        if ($status === 401 || $status === 403) {
            throw new SerpProviderException(
                errorCode: 'SERP_AUTH_FAILED',
                safeMessage: 'Autentikasi SerpApi ditolak. Periksa konfigurasi SERPAPI_API_KEY pada server.',
                retryable: false,
            );
        }

        throw new SerpProviderException(
            errorCode: 'SERP_HTTP_ERROR_'.$status,
            safeMessage: "Layanan SerpApi mengembalikan kesalahan HTTP {$status}.",
            retryable: $status >= 500,
        );
    }

    private function redactSecrets(string $message, string $secret): string
    {
        if ($secret !== '') {
            $message = str_replace($secret, '[REDACTED]', $message);
        }

        return trim(strip_tags($message));
    }
}
