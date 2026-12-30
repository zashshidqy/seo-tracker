<?php

namespace App\Services\Google\OAuth;

use App\Enums\GscConnectionStatus;
use App\Models\GscConnection;
use App\Services\Google\SearchConsole\GscApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GoogleOAuthService
{
    public const AUTH_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    public const REVOKE_ENDPOINT = 'https://oauth2.googleapis.com/revoke';

    public const USERINFO_ENDPOINT = 'https://www.googleapis.com/oauth2/v3/userinfo';

    public const READONLY_SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    public function __construct(
        private readonly GoogleIntegrationConfigService $configService,
    ) {}

    public function isConfigured(): bool
    {
        return $this->configService->isReady();
    }

    public function clientId(): string
    {
        return $this->configService->clientId();
    }

    public function clientSecret(): string
    {
        return $this->configService->clientSecret();
    }

    public function redirectUri(): string
    {
        return $this->configService->redirectUri();
    }

    /**
     * Normalized scheme://host[:port] extracted from configured Redirect URI.
     */
    public function redirectOrigin(): ?string
    {
        return $this->normalizeOrigin($this->redirectUri());
    }

    /**
     * Ensure OAuth initiation runs on the exact same origin (scheme, host, port)
     * as Redirect URI so host-only session cookies survive the Google callback.
     */
    public function isSameOriginAsRedirect(string $requestOrigin): bool
    {
        $expected = $this->redirectOrigin();
        $actual = $this->normalizeOrigin($requestOrigin);

        return $expected !== null && $actual !== null && hash_equals($expected, $actual);
    }

    public function generateState(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Build Authorization Code Flow URL with strictly minimal scopes.
     * Only requests Search Console read-only (+ optional openid email identity to show connected account).
     * Never requests write access, Drive, Gmail, or Calendar.
     */
    public function buildAuthorizationUrl(
        string $state,
        bool $includeIdentity = false,
        bool $forceConsent = false,
        bool $selectAccount = true,
    ): string {
        $scopes = array_values(array_filter(
            (array) config('services.google.scopes', [self::READONLY_SCOPE]),
            static fn ($s): bool => is_string($s) && trim($s) !== ''
        ));

        if ($scopes === []) {
            $scopes = [self::READONLY_SCOPE];
        }

        if ($includeIdentity) {
            foreach (['openid', 'email'] as $idScope) {
                if (! in_array($idScope, $scopes, true)) {
                    $scopes[] = $idScope;
                }
            }
        }

        $params = [
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', $scopes),
            'access_type' => 'offline',
            'include_granted_scopes' => 'false',
            'state' => $state,
        ];

        // Do not force re-consent on every connection unless needed (e.g. missing refresh token)
        if ($forceConsent && $selectAccount) {
            $params['prompt'] = 'select_account consent';
        } elseif ($forceConsent) {
            $params['prompt'] = 'consent';
        } elseif ($selectAccount) {
            $params['prompt'] = 'select_account';
        }

        return self::AUTH_ENDPOINT.'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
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
                    'client_id' => $this->clientId(),
                    'client_secret' => $this->clientSecret(),
                    'redirect_uri' => $this->redirectUri(),
                    'grant_type' => 'authorization_code',
                ]);
        } catch (ConnectionException) {
            throw new GscApiException(
                'OAUTH_NETWORK_ERROR',
                'Layanan Google sedang tidak dapat dijangkau. Coba lagi beberapa saat.',
                503,
                true
            );
        }

        if (! $response->successful()) {
            $googleError = strtolower((string) $response->json('error', ''));
            if ($googleError === 'redirect_uri_mismatch') {
                $this->configService->recordPlatformError('Redirect URI mismatch saat OAuth callback.');
                throw new GscApiException(
                    'OAUTH_REDIRECT_MISMATCH',
                    'Koneksi Google belum dapat diselesaikan karena pengaturan callback sedang diperiksa pengelola platform.',
                    400,
                    false
                );
            }
            if ($googleError === 'invalid_client') {
                $this->configService->recordPlatformError('Google OAuth Client ID atau Client Secret tidak valid.');
                throw new GscApiException(
                    'OAUTH_INVALID_CLIENT',
                    'Layanan koneksi Google sedang tidak tersedia. Hubungi administrator platform.',
                    401,
                    false
                );
            }

            throw new GscApiException(
                'OAUTH_TOKEN_EXCHANGE_FAILED',
                'Gagal menyelesaikan otorisasi Google. Silakan ulangi proses Connect Google.',
                $response->status(),
                false
            );
        }

        $payload = $response->json();
        if (! is_array($payload) || blank($payload['access_token'] ?? null)) {
            throw new GscApiException('OAUTH_INVALID_TOKEN_PAYLOAD', 'Respons autentikasi Google tidak valid. Silakan coba lagi.', 502, false);
        }

        $accessToken = (string) $payload['access_token'];
        $scope = (string) ($payload['scope'] ?? self::READONLY_SCOPE);
        $identity = $this->fetchSafeIdentityIfGranted($accessToken, $scope);

        return [
            'access_token' => $accessToken,
            'refresh_token' => isset($payload['refresh_token']) ? (string) $payload['refresh_token'] : null,
            'expires_in' => isset($payload['expires_in']) ? (int) $payload['expires_in'] : 3600,
            'scope' => $scope,
            'token_type' => (string) ($payload['token_type'] ?? 'Bearer'),
            'google_subject' => $identity['sub'],
            'google_email' => $identity['email'],
            'google_name' => $identity['name'],
        ];
    }

    /**
     * Fetch only safe identity metadata (sub, email, name) if identity scope was granted.
     * Gracefully returns nulls if not granted or unavailable (never blocks connection).
     *
     * @return array{sub: ?string, email: ?string, name: ?string}
     */
    private function fetchSafeIdentityIfGranted(string $accessToken, string $scope): array
    {
        if (! str_contains($scope, 'email') && ! str_contains($scope, 'openid')) {
            return ['sub' => null, 'email' => null, 'name' => null];
        }

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(8)
                ->get(self::USERINFO_ENDPOINT);

            if (! $response->successful()) {
                return ['sub' => null, 'email' => null, 'name' => null];
            }

            $json = $response->json();
            if (! is_array($json)) {
                return ['sub' => null, 'email' => null, 'name' => null];
            }

            return [
                'sub' => filled($json['sub'] ?? null) ? (string) $json['sub'] : null,
                'email' => filled($json['email'] ?? null) ? strtolower(trim((string) $json['email'])) : null,
                'name' => filled($json['name'] ?? null) ? trim((string) $json['name']) : null,
            ];
        } catch (ConnectionException) {
            return ['sub' => null, 'email' => null, 'name' => null];
        }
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

        if ($connection->isServiceAccount()) {
            return app(GoogleServiceAccountService::class)->getAccessToken();
        }

        if ($connection->isCsvImport()) {
            throw new GscApiException(
                'GSC_MANUAL_CSV_ONLY',
                'Koneksi ini bersumber dari Manual CSV Import dan tidak memiliki token Google Search Console API.',
                400,
                false
            );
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
            $this->markConnectionAuthFailure(
                $connection,
                GscConnectionStatus::TokenExpired,
                'OAUTH_REFRESH_TOKEN_MISSING',
                'Sesi akses Google telah berakhir. Klik Hubungkan Ulang Google untuk memperbarui akses.'
            );

            throw new GscApiException(
                'OAUTH_REFRESH_TOKEN_MISSING',
                'Sesi akses Google telah berakhir karena izin offline belum tersedia. Silakan hubungkan ulang akun Google.',
                401,
                false
            );
        }

        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post(self::TOKEN_ENDPOINT, [
                    'client_id' => $this->clientId(),
                    'client_secret' => $this->clientSecret(),
                    'refresh_token' => $refreshToken,
                    'grant_type' => 'refresh_token',
                ]);
        } catch (ConnectionException) {
            throw new GscApiException(
                'OAUTH_NETWORK_ERROR',
                'Google sedang tidak dapat dihubungi saat memperbarui sesi. Coba lagi beberapa saat.',
                503,
                true
            );
        }

        if (! $response->successful()) {
            $error = strtolower((string) $response->json('error', ''));
            $isRevoked = $error === 'invalid_grant' || $response->status() === 400 || $response->status() === 401;
            $status = $isRevoked ? GscConnectionStatus::AccessRevoked : GscConnectionStatus::TokenExpired;
            $message = $isRevoked
                ? 'Akses akun Google telah dicabut atau tidak lagi valid. Silakan hubungkan ulang akun Google Anda.'
                : 'Sesi Google kedaluwarsa. Silakan hubungkan ulang akun Google Anda.';

            $this->markConnectionAuthFailure($connection, $status, $isRevoked ? 'OAUTH_ACCESS_REVOKED' : 'OAUTH_REFRESH_FAILED', $message);

            throw new GscApiException(
                $isRevoked ? 'OAUTH_ACCESS_REVOKED' : 'OAUTH_REFRESH_FAILED',
                $message,
                $response->status(),
                false
            );
        }

        $payload = $response->json();
        if (! is_array($payload) || blank($payload['access_token'] ?? null)) {
            throw new GscApiException('OAUTH_INVALID_TOKEN_PAYLOAD', 'Respons pembaruan token Google tidak valid.', 502, false);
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
            'last_error_code' => null,
            'last_error_message' => null,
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

    private function markConnectionAuthFailure(
        GscConnection $connection,
        GscConnectionStatus $status,
        string $errorCode,
        string $message,
    ): void {
        $connection->update([
            'connection_status' => $status->value,
            'last_error_code' => $errorCode,
            'last_error_message' => $message,
        ]);

        $connection->websites()->update([
            'gsc_connection_status' => $status->value,
            'gsc_last_error' => $message,
        ]);
    }

    private function normalizeOrigin(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($scheme === '' || $host === '') {
            return null;
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : match ($scheme) {
            'http' => 80,
            'https' => 443,
            default => null,
        };

        if ($port === null) {
            return null;
        }

        $isDefaultPort = ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);

        return $isDefaultPort ? "{$scheme}://{$host}" : "{$scheme}://{$host}:{$port}";
    }
}
