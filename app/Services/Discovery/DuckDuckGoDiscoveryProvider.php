<?php

namespace App\Services\Discovery;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Free DuckDuckGo Instant Answer / Public Discovery adapter (zero-cost public JSON API).
 * Strictly labeled as Free Search Discovery — NEVER Google organic ranking.
 */
class DuckDuckGoDiscoveryProvider implements FreeSearchDiscoveryInterface
{
    public const ENDPOINT = 'https://api.duckduckgo.com/';

    public function __construct(private readonly FreeDiscoveryConfigService $configService) {}

    public function key(): string
    {
        return 'duckduckgo_instant';
    }

    public function label(): string
    {
        return 'DuckDuckGo Public Instant API (Free)';
    }

    public function isAvailable(): bool
    {
        if ($this->configService !== null) {
            return $this->configService->isDuckDuckGoEnabled();
        }

        return (bool) config('seo.discovery.duckduckgo_enabled', true);
    }

    public function discover(string $query, string $language = 'id', int $limit = 10): array
    {
        if (! $this->isAvailable()) {
            return [
                'ok' => false,
                'source' => $this->key(),
                'message' => 'DuckDuckGo discovery dinonaktifkan.',
                'results' => [],
            ];
        }

        try {
            $response = Http::withHeaders([
                'User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0'),
                'Accept' => 'application/json',
            ])
                ->timeout(8)
                ->get(self::ENDPOINT, [
                    'q' => trim($query),
                    'format' => 'json',
                    'no_html' => 1,
                    'skip_disambig' => 1,
                ]);
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'source' => $this->key(),
                'message' => 'DuckDuckGo public API tidak dapat dihubungi.',
                'results' => [],
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'source' => $this->key(),
                'message' => 'DuckDuckGo mengembalikan HTTP '.$response->status().'.',
                'results' => [],
            ];
        }

        $json = $response->json();
        if (! is_array($json)) {
            return [
                'ok' => false,
                'source' => $this->key(),
                'message' => 'Respons DuckDuckGo tidak valid.',
                'results' => [],
            ];
        }

        $results = [];
        $push = static function (?string $url, string $title = '', ?string $snippet = null) use (&$results): void {
            $clean = trim((string) $url);
            if ($clean !== '' && preg_match('#^https?://#i', $clean)) {
                $results[] = ['url' => $clean, 'title' => trim($title), 'snippet' => $snippet];
            }
        };

        $push($json['AbstractURL'] ?? null, (string) ($json['Heading'] ?? ''), $json['AbstractText'] ?? null);

        foreach ((array) ($json['Results'] ?? []) as $row) {
            if (is_array($row)) {
                $push($row['FirstURL'] ?? null, (string) ($row['Text'] ?? ''));
            }
        }

        foreach ((array) ($json['RelatedTopics'] ?? []) as $topic) {
            if (! is_array($topic)) {
                continue;
            }
            if (isset($topic['FirstURL'])) {
                $push($topic['FirstURL'], (string) ($topic['Text'] ?? ''));
            } elseif (isset($topic['Topics']) && is_array($topic['Topics'])) {
                foreach ($topic['Topics'] as $sub) {
                    if (is_array($sub)) {
                        $push($sub['FirstURL'] ?? null, (string) ($sub['Text'] ?? ''));
                    }
                }
            }
        }

        return [
            'ok' => true,
            'source' => $this->key(),
            'message' => 'Hasil discovery publik diperoleh dari DuckDuckGo Instant API.',
            'results' => array_slice($results, 0, max(1, min(20, $limit))),
        ];
    }
}
