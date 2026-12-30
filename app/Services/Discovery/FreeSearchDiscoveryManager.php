<?php

namespace App\Services\Discovery;

/**
 * Orchestrates FREE discovery providers with honest diagnostics and automatic fallback.
 * Never calls paid SERP APIs or scrapes Google Search HTML.
 */
class FreeSearchDiscoveryManager
{
    /** @var list<FreeSearchDiscoveryInterface> */
    private array $providers;

    public function __construct(
        SearxngDiscoveryProvider $searxng,
        DuckDuckGoDiscoveryProvider $duckDuckGo,
    ) {
        $this->providers = [$searxng, $duckDuckGo];
    }

    /**
     * @return list<array{key: string, label: string, available: bool}>
     */
    public function providerStatuses(): array
    {
        return array_map(static fn (FreeSearchDiscoveryInterface $p): array => [
            'key' => $p->key(),
            'label' => $p->label(),
            'available' => $p->isAvailable(),
        ], $this->providers);
    }

    /**
     * Try configured free providers in priority order; record failures honestly and fall back cleanly.
     *
     * @return array{
     *     ok: bool,
     *     source: ?string,
     *     results: list<array{url: string, title: string, snippet: ?string}>,
     *     diagnostics: list<array{source: string, ok: bool, message: string, count: int}>
     * }
     */
    public function discover(string $query, string $language = 'id', int $limit = 10): array
    {
        $diagnostics = [];

        foreach ($this->providers as $provider) {
            if (! $provider->isAvailable()) {
                $diagnostics[] = [
                    'source' => $provider->key(),
                    'ok' => false,
                    'message' => 'Tidak dikonfigurasi / nonaktif.',
                    'count' => 0,
                ];

                continue;
            }

            $res = $provider->discover($query, $language, $limit);
            $count = count($res['results']);

            $diagnostics[] = [
                'source' => $provider->key(),
                'ok' => $res['ok'],
                'message' => $res['message'],
                'count' => $count,
            ];

            if ($res['ok'] && $count > 0) {
                return [
                    'ok' => true,
                    'source' => $provider->key(),
                    'results' => $res['results'],
                    'diagnostics' => $diagnostics,
                ];
            }
        }

        return [
            'ok' => false,
            'source' => null,
            'results' => [],
            'diagnostics' => $diagnostics,
        ];
    }
}
