<?php

namespace App\Services\Serp;

use App\Models\SerpProviderConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Adapter: Serper.dev (POST https://google.serper.dev/search, header X-API-KEY, "organic" array).
 * Serper has no device parameter, so non-desktop contexts are refused instead of mislabelled.
 */
class SerperSerpProvider implements SerpAdapterInterface
{
    public const ENDPOINT = 'https://google.serper.dev/search';

    public function __construct(private readonly SerpResultNormalizer $normalizer) {}

    public function key(): string
    {
        return 'serper';
    }

    public function label(): string
    {
        return 'Serper.dev (Google Search API)';
    }

    public function credentialFields(): array
    {
        return [['name' => 'api_key', 'label' => 'API Key', 'secret' => true]];
    }

    public function supportsDevice(): bool
    {
        return false;
    }

    public function search(
        SerpProviderConfig $config,
        string $keyword,
        string $country,
        string $language,
        string $device,
        int $limit,
        ?string $location,
    ): array {
        $limit = max(10, min(50, $limit));
        $payload = [
            'q' => trim($keyword),
            'gl' => strtolower($country),
            'hl' => strtolower($language),
            'num' => $limit,
        ];
        if ($location !== null && trim($location) !== '') {
            $payload['location'] = trim($location);
        }

        try {
            $response = Http::withHeaders(['X-API-KEY' => $config->credential('api_key')])
                ->acceptJson()
                ->timeout(15)
                ->post(self::ENDPOINT, $payload);
        } catch (ConnectionException) {
            return $this->fail('provider_unavailable', 'Gagal menghubungi Serper.dev (timeout/jaringan).');
        }

        if (! $response->successful()) {
            $code = $this->normalizer->errorCodeForHttpStatus($response->status());

            return $this->fail($code, 'Serper.dev menolak permintaan (HTTP '.$response->status().').');
        }

        $organic = $response->json('organic');
        if (! is_array($organic)) {
            return $this->fail('configuration_error', 'Respons Serper.dev tidak berisi array "organic" yang valid.');
        }

        $rows = [];
        foreach ($organic as $entry) {
            if (is_array($entry)) {
                $rows[] = [
                    'position' => $entry['position'] ?? null,
                    'url' => $entry['link'] ?? '',
                    'title' => $entry['title'] ?? '',
                    'snippet' => $entry['snippet'] ?? null,
                    'type' => 'organic',
                ];
            }
        }

        $normalized = $this->normalizer->normalize($rows, $limit);

        return ['ok' => true, 'error_code' => null, 'message' => 'Snapshot organik berhasil diambil.', 'results' => $normalized];
    }

    /**
     * @return array{ok: bool, error_code: ?string, message: string, results: list<mixed>}
     */
    private function fail(string $code, string $message): array
    {
        return ['ok' => false, 'error_code' => $code, 'message' => $message, 'results' => []];
    }
}
