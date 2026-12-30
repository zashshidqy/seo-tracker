<?php

namespace App\Services\Google\SearchConsole;

use App\Enums\GscConnectionStatus;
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
            throw new GscApiException(
                'GSC_NETWORK_ERROR',
                'Google Search Console sedang tidak dapat dijangkau. Coba lagi beberapa saat.',
                503,
                true
            );
        }

        if ($response->status() === 401) {
            throw new GscApiException(
                'OAUTH_ACCESS_REVOKED',
                'Akses akun Google sudah kedaluwarsa atau dicabut. Silakan hubungkan ulang akun Google Anda.',
                401,
                false
            );
        }

        if ($response->status() === 403) {
            throw new GscApiException(
                'GSC_PERMISSION_DENIED',
                'Akun Google ini tidak memiliki izin akses Search Console yang cukup.',
                403,
                false
            );
        }

        if ($response->status() === 429) {
            throw new GscApiException(
                'GSC_QUOTA_EXCEEDED',
                'Batas permintaan ke Google Search Console sedang tercapai. Silakan coba beberapa menit lagi.',
                429,
                true
            );
        }

        if (! $response->successful()) {
            throw new GscApiException(
                'GSC_SITES_API_ERROR',
                'Google Search Console sedang mengalami gangguan sementara. Silakan coba kembali.',
                $response->status(),
                $response->status() >= 500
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
     * Run a lightweight Search Analytics query (rowLimit=1, type=web) to verify real read access.
     *
     * @return array{ok: bool, http_status: int, status: GscConnectionStatus, error_code: ?string, message: string}
     */
    public function testPropertyAccess(GscConnection $connection, string $siteUrl): array
    {
        try {
            $accessToken = $this->oauthService->getValidAccessToken($connection);
        } catch (GscApiException $exception) {
            $status = match ($exception->errorCode) {
                'OAUTH_ACCESS_REVOKED' => GscConnectionStatus::AccessRevoked,
                'OAUTH_REFRESH_TOKEN_MISSING', 'OAUTH_REFRESH_FAILED' => GscConnectionStatus::TokenExpired,
                'OAUTH_NETWORK_ERROR' => GscConnectionStatus::GoogleApiUnavailable,
                default => GscConnectionStatus::AuthorizationRequired,
            };

            return [
                'ok' => false,
                'http_status' => $exception->httpStatus,
                'status' => $status,
                'error_code' => $exception->errorCode,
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
                'status' => GscConnectionStatus::GoogleApiUnavailable,
                'error_code' => 'GSC_NETWORK_ERROR',
                'message' => 'Google Search Console tidak merespons (timeout). Silakan coba uji koneksi ulang.',
            ];
        }

        if ($response->successful()) {
            return [
                'ok' => true,
                'http_status' => $response->status(),
                'status' => GscConnectionStatus::Connected,
                'error_code' => null,
                'message' => "Koneksi berhasil diverifikasi untuk properti {$siteUrl}.",
            ];
        }

        if ($response->status() === 401) {
            return [
                'ok' => false,
                'http_status' => 401,
                'status' => GscConnectionStatus::AccessRevoked,
                'error_code' => 'OAUTH_ACCESS_REVOKED',
                'message' => 'Akses Google kedaluwarsa atau telah dicabut. Silakan hubungkan ulang akun Google Anda.',
            ];
        }

        if ($response->status() === 403) {
            return [
                'ok' => false,
                'http_status' => 403,
                'status' => GscConnectionStatus::PermissionInsufficient,
                'error_code' => 'GSC_PERMISSION_DENIED',
                'message' => 'Akun Google ini tidak memiliki izin cukup untuk membaca data Search Console properti tersebut.',
            ];
        }

        if ($response->status() === 429) {
            return [
                'ok' => false,
                'http_status' => 429,
                'status' => GscConnectionStatus::GoogleApiUnavailable,
                'error_code' => 'GSC_QUOTA_EXCEEDED',
                'message' => 'Batas permintaan Google Search Console API sementara tercapai. Coba lagi dalam beberapa menit.',
            ];
        }

        return [
            'ok' => false,
            'http_status' => $response->status(),
            'status' => GscConnectionStatus::GoogleApiUnavailable,
            'error_code' => 'GSC_API_ERROR',
            'message' => 'Layanan Google Search Console sedang mengalami gangguan sementara. Silakan coba kembali.',
        ];
    }
}
