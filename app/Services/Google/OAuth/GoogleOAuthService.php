<?php

namespace App\Services\Google\OAuth;

use App\Models\GscConnection;
use App\Services\Google\SearchConsole\GscApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GoogleOAuthService
{
    public const AUTH_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    public const REVOKE_ENDPOINT = 'https://oauth2.googleapis.com/revoke';

    public const READONLY_SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    public function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    public function generateState(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function buildAuthorizationUrl(string $state): string
    {
        $scopes = (array) config('services.google.scopes', [self::READONLY_SCOPE]);
        $scopeString = implode(' ', $scopes !== [] ? $scopes : [self::READONLY_SCOPE]);

        $query = http_build_query([
            'client_id' => (string) config('services.google.client_id'),
            'redirect_uri' => (string) config('services.google.redirect'),
            'response_type' => 'code',
            'scope' => $scopeString,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'false',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);

        return self::AUTH_ENDPOINT.'?'.$query;
    }

    /**
     * Exchange an OAuth authorization code for access/refresh tokens server-side.
     *
     * @return array<string, mixed>
     *
     * @throws GscApiException
     */
    public function exchangeCodeForToken(string $code): array
    {
        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post(self::TOKEN_ENDPOINT, [
                    'code' => $code,
                    'client_id' => (string) config('services.google.client_id'),
                    'client_secret' => (string) config('services.google.client_secret'),
                    'redirect_uri' => (string) config('services.google.redirect'),
                    'grant_type' => 'authorization_code',
                ]);
        } catch (ConnectionException) {
            throw new GscApiException('OAUTH_NETWORK_ERROR', 'Gagal menghubungi server Google OAuth.', 503, true);
        }

        if (! $response->successful()) {
            throw new GscApiException(
                'OAUTH_TOKEN_EXCHANGE_FAILED',
                'Gagal menukar authorization code dengan token Google OAuth.',
                $response->status(),
                false
            );
        }

        $payload = $response->json();
        if (! is_array($payload) || blank($payload['access_token'] ?? null)) {
            throw new GscApiException('OAUTH_INVALID_TOKEN_PAYLOAD', 'Respons token Google OAuth tidak valid.', 502, false);
        }

        return [
            'access_token' => (string) $payload['access_token'],
            'refresh_token' => isset($payload['refresh_token']) ? (string) $payload['refresh_token'] : null,
            'expires_in' => isset($payload['expires_in']) ? (int) $payload['expires_in'] : 3600,
            'scope' => (string) ($payload['scope'] ?? self::READONLY_SCOPE),
            'token_type' => (string) ($payload['token_type'] ?? 'Bearer'),
        ];
    }

    /**
     * Return a valid access token, refreshing server-side if expired or expiring within 60 seconds.
     *
     * @throws GscApiException
     */
    public function getValidAccessToken(GscConnection $connection): string
    {
        if (! $connection->isConnected()) {
            throw new GscApiException('GSC_DISCONNECTED', 'Koneksi Google Search Console sudah diputus.', 401, false);
        }

        $tokenData = is_array($connection->encrypted_token) ? $connection->encrypted_token : [];
        $accessToken = (string) ($tokenData['access_token'] ?? '');

        $needsRefresh = $accessToken === ''
            || ($connection->token_expires_at !== null && $connection->token_expires_at->subSeconds(60)->isPast());

        if (! $needsRefresh) {
            return $accessToken;
        }

        $refreshed = $this->refreshAccessToken($connection);
        $freshData = is_array($refreshed->encrypted_token) ? $refreshed->encrypted_token : [];

        return (string) ($freshData['access_token'] ?? '');
    }

    /**
     * @throws GscApiException
     */
    public function refreshAccessToken(GscConnection $connection): GscConnection
    {
        $tokenData = is_array($connection->encrypted_token) ? $connection->encrypted_token : [];
        $refreshToken = (string) ($tokenData['refresh_token'] ?? '');

        if ($refreshToken === '') {
            throw new GscApiException(
                'OAUTH_REFRESH_TOKEN_MISSING',
                'Refresh token tidak tersedia. Silakan lakukan Reconnect Google OAuth.',
                401,
                false
            );
        }

        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post(self::TOKEN_ENDPOINT, [
                    'client_id' => (string) config('services.google.client_id'),
                    'client_secret' => (string) config('services.google.client_secret'),
                    'refresh_token' => $refreshToken,
                    'grant_type' => 'refresh_token',
                ]);
        } catch (ConnectionException) {
            throw new GscApiException('OAUTH_NETWORK_ERROR', 'Gagal menghubungi Google OAuth saat refresh token.', 503, true);
        }

        if (! $response->successful()) {
            throw new GscApiException(
                'OAUTH_REFRESH_FAILED',
                'Refresh token Google ditolak atau telah dicabut. Silakan hubungkan ulang akun Google.',
                $response->status(),
                false
            );
        }

        $payload = $response->json();
        if (! is_array($payload) || blank($payload['access_token'] ?? null)) {
            throw new GscApiException('OAUTH_INVALID_TOKEN_PAYLOAD', 'Respons refresh token Google tidak valid.', 502, false);
        }

        $expiresIn = isset($payload['expires_in']) ? (int) $payload['expires_in'] : 3600;

        $connection->update([
            'encrypted_token' => [
                'access_token' => (string) $payload['access_token'],
                'refresh_token' => isset($payload['refresh_token']) ? (string) $payload['refresh_token'] : $refreshToken,
                'scope' => (string) ($payload['scope'] ?? ($tokenData['scope'] ?? self::READONLY_SCOPE)),
                'token_type' => (string) ($payload['token_type'] ?? 'Bearer'),
            ],
            'token_expires_at' => now()->addSeconds($expiresIn),
        ]);

        return $connection->fresh();
    }

    /**
     * Best-effort OAuth token revocation at Google on disconnect.
     */
    public function revokeToken(string $token): bool
    {
        if (trim($token) === '') {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post(self::REVOKE_ENDPOINT, ['token' => $token]);

            return $response->successful();
        } catch (ConnectionException) {
            return false;
        }
    }
}
