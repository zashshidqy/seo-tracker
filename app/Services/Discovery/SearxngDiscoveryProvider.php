<?php

namespace App\Services\Discovery;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Self-hosted SearXNG JSON API adapter (100% free, open-source metasearch).
 * Activated when SEARXNG_BASE_URL is configured in environment/config.
 */
class SearxngDiscoveryProvider implements FreeSearchDiscoveryInterface
{
    public function __construct(private readonly FreeDiscoveryConfigService $configService) {}

    public function key(): string
    {
        return 'searxng';
    }

    public function label(): string
    {
        return 'Self-Hosted SearXNG (Free)';
    }

    public function baseUrl(): string
    {
        if ($this->configService !== null) {
            return $this->configService->searxngBaseUrl();
        }

        return rtrim(trim((string) config('seo.discovery.searxng_url', env('SEARXNG_BASE_URL', ''))), '/');
    }

    public function isAvailable(): bool
    {
        $url = $this->baseUrl();

        return $url !== '' && (bool) preg_match('#^https?://#i', $url);
    }

    public function discover(string $query, string $language = 'id', int $limit = 10): array
    {
        if (! $this->isAvailable()) {
            return [
                'ok' => false,
                'source' => $this->key(),
                'message' => 'SEARXNG_BASE_URL belum dikonfigurasi.',
                'results' => [],
            ];
        }

        try {
            $response = Http::withHeaders([
                'User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0'),
                'Accept' => 'application/json',
            ])
                ->timeout(10)
                ->get($this->baseUrl().'/search', [
                    'q' => trim($query),
                    'format' => 'json',
                    'language' => strtolower($language),
                    'categories' => 'general',
                ]);
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'source' => $this->key(),
                'message' => 'SearXNG instance tidak dapat dihubungi (timeout/jaringan).',
                'results' => [],
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'source' => $this->key(),
                'message' => 'SearXNG mengembalikan HTTP '.$response->status().'.',
                'results' => [],
            ];
        }

        $items = $response->json('results');
        if (! is_array($items)) {
            return [
                'ok' => false,
                'source' => $this->key(),
                'message' => 'Format JSON SearXNG tidak berisi array results.',
                'results' => [],
            ];
        }

        $results = [];
        foreach (array_slice($items, 0, max(1, min(20, $limit))) as $item) {
            if (! is_array($item) || blank($item['url'] ?? null)) {
                continue;
            }
            $url = trim((string) $item['url']);
            if (! preg_match('#^https?://#i', $url)) {
                continue;
            }
            $results[] = [
                'url' => $url,
                'title' => trim((string) ($item['title'] ?? '')),
                'snippet' => isset($item['content']) ? trim((string) $item['content']) : null,
            ];
        }

        return [
            'ok' => true,
            'source' => $this->key(),
            'message' => 'Hasil discovery diperoleh dari SearXNG.',
            'results' => $results,
        ];
    }
}
