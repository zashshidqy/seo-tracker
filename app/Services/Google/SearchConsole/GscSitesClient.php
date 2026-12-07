<?php

namespace App\Services\Google\SearchConsole;

use App\Models\GscConnection;
use App\Services\Google\OAuth\GoogleOAuthService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GscSitesClient
{
    public const SITES_ENDPOINT = 'https://www.googleapis.com/webmasters/v3/sites';

    public function __construct(private readonly GoogleOAuthService $oauthService) {}

    /**
     * Fetch properties accessible to the authorized Google account verbatim as returned by Sites API.
     *
     * @return list<array{siteUrl: string, permissionLevel: string}>
     *
     * @throws GscApiException
     */
    public function listProperties(GscConnection $connection): array
    {
        $accessToken = $this->oauthService->getValidAccessToken($connection);

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(15)
                ->get(self::SITES_ENDPOINT);
        } catch (ConnectionException) {
            throw new GscApiException('GSC_NETWORK_ERROR', 'Gagal menghubungi Google Search Console Sites API.', 503, true);
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new GscApiException(
                'GSC_PERMISSION_DENIED',
                'Akun Google tidak memiliki izin akses Search Console atau token sudah dicabut.',
                $response->status(),
                false
            );
        }

        if (! $response->successful()) {
            throw new GscApiException(
                'GSC_SITES_API_ERROR',
                "Gagal mengambil daftar properti GSC (HTTP {$response->status()}).",
                $response->status(),
                $response->status() === 429 || $response->status() >= 500
            );
        }

        $entries = $response->json('siteEntry');
        if (! is_array($entries)) {
            return [];
        }

        $properties = [];
        foreach ($entries as $entry) {
            if (! is_array($entry) || blank($entry['siteUrl'] ?? null)) {
                continue;
            }

            $permission = (string) ($entry['permissionLevel'] ?? 'siteUnverifiedUser');
            if ($permission === 'siteUnverifiedUser') {
                continue;
            }

            // Preserve siteUrl verbatim from Google API (URL-prefix or sc-domain:).
            $properties[] = [
                'siteUrl' => (string) $entry['siteUrl'],
                'permissionLevel' => $permission,
            ];
        }

        return $properties;
    }

    /**
     * Run a lightweight Search Analytics query (rowLimit=1, type=web) to verify read access.
     *
     * @return array{ok: bool, http_status: int, message: string}
     */
    public function testPropertyAccess(GscConnection $connection, string $siteUrl): array
    {
        try {
            $accessToken = $this->oauthService->getValidAccessToken($connection);
        } catch (GscApiException $exception) {
            return [
                'ok' => false,
                'http_status' => $exception->httpStatus,
                'message' => $exception->getMessage(),
            ];
        }

        $endpoint = self::SITES_ENDPOINT.'/'.rawurlencode($siteUrl).'/searchAnalytics/query';

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(15)
                ->post($endpoint, [
                    'startDate' => now('America/Los_Angeles')->subDays(7)->toDateString(),
                    'endDate' => now('America/Los_Angeles')->subDays(2)->toDateString(),
                    'type' => 'web',
                    'rowLimit' => 1,
                ]);
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'http_status' => 503,
                'message' => 'Koneksi ke Search Analytics API gagal atau timeout.',
            ];
        }

        if ($response->successful()) {
            return [
                'ok' => true,
                'http_status' => $response->status(),
                'message' => "Koneksi berhasil! Akses read-only terverifikasi untuk properti {$siteUrl}.",
            ];
        }

        if ($response->status() === 401 || $response->status() === 403) {
            return [
                'ok' => false,
                'http_status' => $response->status(),
                'message' => 'Izin akses ditolak oleh Google Search Console (401/403). Periksa hak akses akun Google pada properti ini.',
            ];
        }

        return [
            'ok' => false,
            'http_status' => $response->status(),
            'message' => "Test koneksi gagal dengan status HTTP {$response->status()}.",
        ];
    }
}
