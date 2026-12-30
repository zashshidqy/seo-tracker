<?php

namespace App\Services\Serp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Authorized REST API integration for Serper.dev Google Search JSON API.
 * Strictly API-based (zero HTML scraping of Google Search) and separates organic results from ads.
 */
class SerperSerpProvider implements SerpProviderInterface
{
    public const ENDPOINT = 'https://google.serper.dev/search';

    public function __construct(
        private readonly SerpProviderConfigService $config,
    ) {}

    public function key(): string
    {
        return 'serper';
    }

    public function name(): string
    {
        return 'Serper.dev (Google Search API)';
    }

    public function isConfigured(): bool
    {
        return $this->config->provider() === 'serper'
            && $this->config->isEnabled()
            && $this->config->apiKey() !== '';
    }

    public function search(
        string $keyword,
        string $country = 'ID',
        string $language = 'id',
        string $device = 'desktop',
        int $limit = 20,
        ?string $location = null,
    ): array {
        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'provider' => 'serper',
                'status' => 'unconfigured',
                'message' => 'SERP provider Serper.dev belum diaktifkan atau API Key belum diisi oleh Master Admin.',
                'results' => [],
            ];
        }

        $payload = [
            'q' => trim($keyword),
            'gl' => strtolower($country),
            'hl' => strtolower($language),
            'num' => max(10, min(30, $limit)),
        ];

        if ($location !== null && trim($location) !== '') {
            $payload['location'] = trim($location);
        }

        try {
            $response = Http::withHeaders([
                'X-API-KEY' => $this->config->apiKey(),
                'Content-Type' => 'application/json',
            ])
                ->acceptJson()
                ->timeout(15)
                ->post(self::ENDPOINT, $payload);
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'provider' => 'serper',
                'status' => 'failed',
                'message' => 'Gagal menghubungi SERP API (timeout/jaringan). Silakan coba lagi.',
                'results' => [],
            ];
        }

        if ($response->status() === 401 || $response->status() === 403) {
            return [
                'ok' => false,
                'provider' => 'serper',
                'status' => 'failed',
                'message' => 'API Key SERP provider ditolak. Hubungi Master Admin untuk memeriksa konfigurasi.',
                'results' => [],
            ];
        }

        if ($response->status() === 429) {
            return [
                'ok' => false,
                'provider' => 'serper',
                'status' => 'failed',
                'message' => 'Batas rate limit / kredit SERP provider tercapai.',
                'results' => [],
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'provider' => 'serper',
                'status' => 'failed',
                'message' => 'SERP API mengembalikan gangguan sementara (HTTP '.$response->status().').',
                'results' => [],
            ];
        }

        // Only read explicit 'organic' array — ads, sponsored & non-organic blocks are excluded
        $organic = $response->json('organic');
        if (! is_array($organic)) {
            return [
                'ok' => true,
                'provider' => 'serper',
                'status' => 'completed',
                'message' => 'Snapshot selesai tetapi tidak ada hasil organik yang dikembalikan.',
                'results' => [],
            ];
        }

        $results = [];
        $fallbackPos = 1;
        foreach ($organic as $entry) {
            if (! is_array($entry) || blank($entry['link'] ?? null)) {
                continue;
            }
            $pos = isset($entry['position']) && is_numeric($entry['position']) ? (int) $entry['position'] : $fallbackPos;
            $fallbackPos = $pos + 1;

            $results[] = [
                'position' => max(1, $pos),
                'url' => trim((string) $entry['link']),
                'title' => trim((string) ($entry['title'] ?? '')),
                'snippet' => isset($entry['snippet']) ? trim((string) $entry['snippet']) : null,
                'result_type' => 'organic',
            ];
        }

        return [
            'ok' => true,
            'provider' => 'serper',
            'status' => 'completed',
            'message' => 'Snapshot organik berhasil diambil.',
            'results' => array_slice($results, 0, max(10, min(30, $limit))),
        ];
    }
}
