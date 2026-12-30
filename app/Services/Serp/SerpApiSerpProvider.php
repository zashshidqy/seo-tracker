<?php

namespace App\Services\Serp;

use App\Models\SerpProviderConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Adapter: SerpApi (GET https://serpapi.com/search.json, engine=google, "organic_results" array).
 * Written from the public SerpApi documentation; NOT yet verified against a live account.
 */
class SerpApiSerpProvider implements SerpAdapterInterface
{
    public const ENDPOINT = 'https://serpapi.com/search.json';

    public function __construct(private readonly SerpResultNormalizer $normalizer) {}

    public function key(): string
    {
        return 'serpapi';
    }

    public function label(): string
    {
        return 'SerpApi (Google Search)';
    }

    public function credentialFields(): array
    {
        return [['name' => 'api_key', 'label' => 'API Key', 'secret' => true]];
    }

    public function supportsDevice(): bool
    {
        return true;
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
        $limit = max(10, min(30, $limit));
        $query = [
            'engine' => 'google',
            'q' => trim($keyword),
            'gl' => strtolower($country),
            'hl' => strtolower($language),
            'num' => $limit,
            'device' => $device === 'mobile' ? 'mobile' : 'desktop',
            'api_key' => $config->credential('api_key'),
        ];
        if ($location !== null && trim($location) !== '') {
            $query['location'] = trim($location);
        }

        try {
            $response = Http::acceptJson()->timeout(20)->get(self::ENDPOINT, $query);
        } catch (ConnectionException) {
            return $this->fail('provider_unavailable', 'Gagal menghubungi SerpApi (timeout/jaringan).');
        }

        if (! $response->successful()) {
            $code = $this->normalizer->errorCodeForHttpStatus($response->status());

            return $this->fail($code, 'SerpApi menolak permintaan (HTTP '.$response->status().').');
        }

        if (is_string($response->json('error')) && $response->json('error') !== '') {
            // SerpApi reports "no results" as an error string but with a valid, empty response.
            if (stripos((string) $response->json('error'), "hasn't returned any results") !== false) {
                return ['ok' => true, 'error_code' => null, 'message' => 'Tidak ada hasil organik.', 'results' => []];
            }

            return $this->fail('configuration_error', 'SerpApi: '.mb_substr((string) $response->json('error'), 0, 150));
        }

        $organic = $response->json('organic_results');
        if (! is_array($organic)) {
            return $this->fail('configuration_error', 'Respons SerpApi tidak berisi "organic_results" yang valid.');
        }

        $rows = [];
        foreach ($organic as $entry) {
            if (is_array($entry)) {
                $rows[] = [
                    'position' => $entry['position'] ?? null,
                    'url' => $entry['link'] ?? '',
                    'title' => $entry['title'] ?? '',
                    'snippet' => $entry['snippet'] ?? null,
                ];
            }
        }

        return ['ok' => true, 'error_code' => null, 'message' => 'Snapshot organik berhasil diambil.', 'results' => $this->normalizer->normalize($rows, $limit)];
    }

    /**
     * @return array{ok: bool, error_code: ?string, message: string, results: list<mixed>}
     */
    private function fail(string $code, string $message): array
    {
        return ['ok' => false, 'error_code' => $code, 'message' => $message, 'results' => []];
    }
}
