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
 * DataForSEO Google Organic SERP Live API driver.
 *
 * Official Indonesia country-level location code: 2360 (Indonesia, Nationwide — never Jakarta).
 * Supports desktop & mobile devices and depth up to 30+ organic results.
 */
class DataForSeoSerpProvider implements SerpRankProviderInterface
{
    public const INDONESIA_LOCATION_CODE = 2360;

    public function name(): string
    {
        return 'dataforseo';
    }

    public function displayName(): string
    {
        return 'DataForSEO (Google Organic Live)';
    }

    public function isConfigured(): bool
    {
        $login = trim((string) config('seo.serp.providers.dataforseo.login', ''));
        $password = trim((string) config('seo.serp.providers.dataforseo.password', ''));

        return $login !== '' && $password !== '';
    }

    public function supportsIndonesiaNationwide(): bool
    {
        return true;
    }

    public function indonesiaLocationCode(): ?int
    {
        return (int) config('seo.serp.providers.dataforseo.indonesia_location_code', self::INDONESIA_LOCATION_CODE);
    }

    public function estimatedCostPerRequestUsd(int $depth = 30): float
    {
        $configured = (float) config('seo.serp.providers.dataforseo.cost_per_request_usd_depth_30', 0.0060);
        if ($depth === 30) {
            return $configured;
        }

        $pages = max(1, (int) ceil($depth / 10));

        return round(0.0020 * $pages, 6);
    }

    public function fetchOrganicResults(SerpSearchRequest $request): SerpSearchResponse
    {
        if (! $this->isConfigured()) {
            throw new SerpProviderException(
                errorCode: 'SERP_PROVIDER_UNCONFIGURED',
                safeMessage: 'Provider SERP (DataForSEO) belum dikonfigurasi. Lengkapi DATAFORSEO_LOGIN dan DATAFORSEO_PASSWORD pada konfigurasi server.',
                retryable: false,
            );
        }

        $baseUrl = rtrim((string) config('seo.serp.providers.dataforseo.base_url', 'https://api.dataforseo.com'), '/');
        $login = (string) config('seo.serp.providers.dataforseo.login', '');
        $password = (string) config('seo.serp.providers.dataforseo.password', '');
        $timeout = max(5, (int) config('seo.serp.timeout_seconds', 30));

        // Always use official Indonesia country-level code (2360) for ID nationwide; never fall back to Jakarta.
        $locationCode = $request->locationCode ?? $this->indonesiaLocationCode() ?? self::INDONESIA_LOCATION_CODE;
        $depth = min(max($request->depth, 10), 100);

        $payload = [[
            'keyword' => $request->keyword,
            'location_code' => $locationCode,
            'language_code' => strtolower($request->languageCode),
            'device' => $request->device->value,
            'depth' => $depth,
        ]];

        try {
            $response = Http::withBasicAuth($login, $password)
                ->acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->post($baseUrl.'/v3/serp/google/organic/live/regular', $payload);
        } catch (ConnectionException $e) {
            throw new SerpProviderException(
                errorCode: 'SERP_NETWORK_TIMEOUT',
                safeMessage: 'Koneksi ke DataForSEO timeout atau terputus. Coba ulangi beberapa saat lagi.',
                retryable: true,
                previous: $e,
            );
        }

        $this->assertHttpOk($response);

        $body = $response->json();
        if (! is_array($body)) {
            throw new SerpProviderException(
                errorCode: 'SERP_INVALID_RESPONSE',
                safeMessage: 'Respons API DataForSEO tidak valid.',
                retryable: true,
            );
        }

        $topStatus = (int) ($body['status_code'] ?? 0);
        if ($topStatus !== 20000) {
            throw $this->mapApiError($topStatus, (string) ($body['status_message'] ?? 'Permintaan DataForSEO gagal.'));
        }

        $task = $body['tasks'][0] ?? null;
        if (! is_array($task)) {
            throw new SerpProviderException(
                errorCode: 'SERP_EMPTY_TASK',
                safeMessage: 'Respons DataForSEO tidak menyertakan data task.',
                retryable: true,
            );
        }

        $taskStatus = (int) ($task['status_code'] ?? 0);
        if ($taskStatus !== 20000) {
            throw $this->mapApiError($taskStatus, (string) ($task['status_message'] ?? 'Task SERP DataForSEO gagal.'));
        }

        $resultBlock = $task['result'][0] ?? $task['data'] ?? [];
        $items = is_array($resultBlock['items'] ?? null) ? $resultBlock['items'] : [];

        $organicResults = [];
        $organicCounter = 0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            if (strtolower((string) ($item['type'] ?? '')) !== 'organic') {
                continue;
            }

            $url = trim((string) ($item['url'] ?? ''));
            if ($url === '') {
                continue;
            }

            $organicCounter++;
            $rankGroup = isset($item['rank_group']) && is_numeric($item['rank_group'])
                ? (int) $item['rank_group']
                : $organicCounter;

            if ($rankGroup < 1) {
                continue;
            }

            $organicResults[] = new SerpOrganicResult(
                position: $rankGroup,
                url: $url,
                title: trim((string) ($item['title'] ?? '')),
                domain: isset($item['domain']) && is_string($item['domain']) ? strtolower(trim($item['domain'])) : null,
            );
        }

        $cost = isset($task['cost']) && is_numeric($task['cost'])
            ? (float) $task['cost']
            : (isset($body['cost']) && is_numeric($body['cost']) ? (float) $body['cost'] : $this->estimatedCostPerRequestUsd($depth));

        return new SerpSearchResponse(
            provider: $this->name(),
            providerRequestId: isset($task['id']) && is_string($task['id']) ? trim($task['id']) : null,
            countryCode: strtoupper($request->countryCode),
            locationName: $request->locationName,
            locationCode: $locationCode,
            languageCode: strtolower($request->languageCode),
            device: $request->device,
            depth: $depth,
            organicResults: $organicResults,
            costUsd: $cost,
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
                safeMessage: 'Batas rate limit DataForSEO tercapai (HTTP 429). Sistem akan menjadwalkan ulang secara aman.',
                retryable: true,
                rateLimited: true,
            );
        }

        if ($status === 401 || $status === 403) {
            throw new SerpProviderException(
                errorCode: 'SERP_AUTH_FAILED',
                safeMessage: 'Autentikasi DataForSEO ditolak. Periksa konfigurasi kredensial provider pada server.',
                retryable: false,
            );
        }

        if ($status === 402) {
            throw new SerpProviderException(
                errorCode: 'SERP_INSUFFICIENT_CREDITS',
                safeMessage: 'Saldo kredit DataForSEO tidak mencukupi untuk menjalankan pemeriksaan SERP.',
                retryable: false,
            );
        }

        throw new SerpProviderException(
            errorCode: 'SERP_HTTP_ERROR_'.$status,
            safeMessage: "Layanan DataForSEO mengembalikan kesalahan HTTP {$status}.",
            retryable: $status >= 500,
        );
    }

    private function mapApiError(int $code, string $message): SerpProviderException
    {
        if ($code === 40200 || $code === 40201) {
            return new SerpProviderException(
                errorCode: 'SERP_INSUFFICIENT_CREDITS',
                safeMessage: 'Saldo atau batas kredit DataForSEO tidak mencukupi.',
                retryable: false,
            );
        }

        if ($code === 40100 || $code === 40101) {
            return new SerpProviderException(
                errorCode: 'SERP_AUTH_FAILED',
                safeMessage: 'Autentikasi DataForSEO tidak valid. Periksa kredensial pada konfigurasi server.',
                retryable: false,
            );
        }

        if ($code === 40202 || $code === 42900) {
            return new SerpProviderException(
                errorCode: 'SERP_RATE_LIMITED',
                safeMessage: 'Batas laju permintaan DataForSEO tercapai. Coba lagi beberapa saat.',
                retryable: true,
                rateLimited: true,
            );
        }

        $safe = mb_substr(trim(strip_tags($message)), 0, 200);

        return new SerpProviderException(
            errorCode: 'SERP_PROVIDER_ERROR_'.$code,
            safeMessage: $safe !== '' ? "DataForSEO gagal ({$code}): {$safe}" : "DataForSEO mengembalikan kode kesalahan {$code}.",
            retryable: $code >= 50000,
        );
    }
}
