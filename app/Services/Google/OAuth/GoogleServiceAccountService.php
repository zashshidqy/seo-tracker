<?php

namespace App\Services\Google\OAuth;

use App\Enums\WebsiteVerificationStatus;
use App\Models\ApplicationSetting;
use App\Models\GscConnection;
use App\Models\User;
use App\Models\Website;
use App\Services\ActivityLogger;
use App\Services\Google\SearchConsole\GscApiException;
use App\Services\Google\SearchConsole\GscSitesClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

class GoogleServiceAccountService
{
    public const SETTING_ENCRYPTED_JSON_KEY = 'gsc_service_account_encrypted_json';

    public const SETTING_AUTH_MODE_KEY = 'gsc_auth_mode';

    public const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    public const READONLY_SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function authMode(): string
    {
        $stored = ApplicationSetting::query()->where('key', self::SETTING_AUTH_MODE_KEY)->value('value');
        $mode = strtolower(trim((string) ($stored ?: config('services.google.gsc_auth_mode', 'service_account'))));

        return in_array($mode, ['service_account', 'oauth'], true) ? $mode : 'service_account';
    }

    public function setAuthMode(string $mode, User $actor, ?string $ipAddress = null): string
    {
        $normalized = in_array($mode, ['service_account', 'oauth'], true) ? $mode : 'service_account';

        ApplicationSetting::query()->updateOrCreate(
            ['key' => self::SETTING_AUTH_MODE_KEY],
            ['value' => $normalized, 'updated_by' => $actor->id],
        );

        $this->activityLogger->log(
            action: 'gsc.auth_mode_updated',
            actor: $actor,
            metadata: ['auth_mode' => $normalized],
            ipAddress: $ipAddress,
        );

        return $normalized;
    }

    public function isConfigured(): bool
    {
        return $this->loadCredentials() !== null;
    }

    public function clientEmail(): ?string
    {
        $creds = $this->loadCredentials();

        return $creds['client_email'] ?? null;
    }

    public function projectId(): ?string
    {
        $creds = $this->loadCredentials();

        return $creds['project_id'] ?? null;
    }

    /**
     * Safe status summary suitable for Admin UI (NEVER includes private key or raw JSON).
     *
     * @return array{
     *     configured: bool,
     *     auth_mode: string,
     *     client_email: ?string,
     *     project_id: ?string,
     *     credential_source: string,
     *     scope: string
     * }
     */
    public function statusSummary(): array
    {
        $source = $this->credentialSource();
        $creds = $this->loadCredentials();

        return [
            'configured' => $creds !== null,
            'auth_mode' => $this->authMode(),
            'client_email' => $creds['client_email'] ?? null,
            'project_id' => $creds['project_id'] ?? null,
            'credential_source' => $source,
            'scope' => self::READONLY_SCOPE,
        ];
    }

    /**
     * Save Service Account JSON encrypted at rest in application_settings.
     * Never writes private key to logs or exposes it back to frontend.
     *
     * @return array{ok: bool, client_email: ?string, message: string}
     */
    public function saveEncryptedCredentials(string $rawJson, User $actor, ?string $ipAddress = null): array
    {
        $parsed = $this->parseAndValidateJson($rawJson);
        if ($parsed === null) {
            return [
                'ok' => false,
                'client_email' => null,
                'message' => 'Format JSON Service Account tidak valid. Pastikan file JSON resmi Google Cloud berisi type="service_account", client_email, dan private_key yang valid.',
            ];
        }

        // Verify the private key can actually be parsed by OpenSSL before storing
        $keyResource = @openssl_pkey_get_private($parsed['private_key']);
        if ($keyResource === false) {
            return [
                'ok' => false,
                'client_email' => null,
                'message' => 'Private key di dalam JSON Service Account tidak dapat dibaca oleh OpenSSL. Periksa kembali file JSON dari Google Cloud.',
            ];
        }

        $encrypted = Crypt::encryptString(json_encode([
            'type' => 'service_account',
            'project_id' => $parsed['project_id'],
            'client_email' => $parsed['client_email'],
            'private_key' => $parsed['private_key'],
            'token_uri' => $parsed['token_uri'],
        ], JSON_THROW_ON_ERROR));

        ApplicationSetting::query()->updateOrCreate(
            ['key' => self::SETTING_ENCRYPTED_JSON_KEY],
            ['value' => $encrypted, 'updated_by' => $actor->id],
        );

        Cache::forget($this->tokenCacheKey($parsed['client_email']));

        $this->activityLogger->log(
            action: 'gsc.service_account_saved',
            actor: $actor,
            metadata: [
                'client_email' => $parsed['client_email'],
                'project_id' => $parsed['project_id'],
            ],
            ipAddress: $ipAddress,
        );

        return [
            'ok' => true,
            'client_email' => $parsed['client_email'],
            'message' => 'Kredensial Service Account ('.$parsed['client_email'].') berhasil disimpan secara terenkripsi di server.',
        ];
    }

    public function clearEncryptedCredentials(User $actor, ?string $ipAddress = null): void
    {
        $email = $this->clientEmail();
        ApplicationSetting::query()->where('key', self::SETTING_ENCRYPTED_JSON_KEY)->delete();

        if ($email !== null) {
            Cache::forget($this->tokenCacheKey($email));
        }

        $this->activityLogger->log(
            action: 'gsc.service_account_cleared',
            actor: $actor,
            ipAddress: $ipAddress,
        );
    }

    /**
     * Exchange RS256-signed Service Account JWT for a short-lived read-only Google OAuth2 access token.
     *
     * @throws GscApiException
     */
    public function getAccessToken(bool $forceRefresh = false): string
    {
        $creds = $this->loadCredentials();
        if ($creds === null) {
            throw new GscApiException(
                'GSC_SERVICE_ACCOUNT_NOT_CONFIGURED',
                'Service Account Google Search Console belum dikonfigurasi oleh Administrator.',
                400,
                false,
            );
        }

        $cacheKey = $this->tokenCacheKey($creds['client_email']);
        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $jwt = $this->buildSignedJwtAssertion($creds);

        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post($creds['token_uri'], [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);
        } catch (ConnectionException) {
            throw new GscApiException(
                'GSC_SERVICE_ACCOUNT_NETWORK_ERROR',
                'Gagal menghubungi server token Google OAuth2 untuk Service Account.',
                503,
                true,
            );
        }

        if (! $response->successful()) {
            throw new GscApiException(
                'GSC_SERVICE_ACCOUNT_TOKEN_FAILED',
                'Autentikasi Service Account ditolak oleh Google (HTTP '.$response->status().'). Pastikan Service Account aktif dan jam server sinkron.',
                $response->status(),
                false,
            );
        }

        $accessToken = trim((string) $response->json('access_token', ''));
        if ($accessToken === '') {
            throw new GscApiException(
                'GSC_SERVICE_ACCOUNT_INVALID_RESPONSE',
                'Respons access token Service Account dari Google tidak valid.',
                502,
                false,
            );
        }

        $expiresIn = max(120, (int) $response->json('expires_in', 3600));
        Cache::put($cacheKey, $accessToken, now()->addSeconds(max(60, $expiresIn - 120)));

        return $accessToken;
    }

    /**
     * Test Service Account token acquisition and list accessible GSC properties via official Sites API.
     * Never claims success before Google API actually responds with HTTP 200.
     *
     * @return array{
     *     ok: bool,
     *     http_status: int,
     *     api_enabled: bool,
     *     properties: list<array{siteUrl: string, permissionLevel: string}>,
     *     message: string
     * }
     */
    public function testConnection(): array
    {
        try {
            $token = $this->getAccessToken(forceRefresh: true);
        } catch (GscApiException $e) {
            return [
                'ok' => false,
                'http_status' => $e->httpStatus,
                'api_enabled' => false,
                'properties' => [],
                'message' => $e->getMessage(),
            ];
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(15)
                ->get(GscSitesClient::SITES_ENDPOINT);
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'http_status' => 503,
                'api_enabled' => false,
                'properties' => [],
                'message' => 'Gagal menghubungi Google Search Console API (timeout/jaringan).',
            ];
        }

        if ($response->status() === 403) {
            return [
                'ok' => false,
                'http_status' => 403,
                'api_enabled' => false,
                'properties' => [],
                'message' => 'Akses Google Search Console API ditolak (HTTP 403). Pastikan Google Search Console API sudah diaktifkan di Google Cloud Console.',
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'http_status' => $response->status(),
                'api_enabled' => false,
                'properties' => [],
                'message' => 'Pengujian Service Account gagal dengan HTTP '.$response->status().'.',
            ];
        }

        $entries = $response->json('siteEntry');
        $properties = [];
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if (! is_array($entry) || blank($entry['siteUrl'] ?? null)) {
                    continue;
                }
                $permission = (string) ($entry['permissionLevel'] ?? 'siteUnverifiedUser');
                if ($permission === 'siteUnverifiedUser') {
                    continue;
                }
                $properties[] = [
                    'siteUrl' => (string) $entry['siteUrl'],
                    'permissionLevel' => $permission,
                ];
            }
        }

        $count = count($properties);

        return [
            'ok' => true,
            'http_status' => 200,
            'api_enabled' => true,
            'properties' => $properties,
            'message' => $count > 0
                ? "Koneksi Service Account berhasil! Ditemukan {$count} properti Search Console yang dapat diakses."
                : 'Koneksi Service Account & API berhasil, namun belum ada properti Search Console yang memberi akses baca ke email Service Account ini.',
        ];
    }

    /**
     * Test and bind a specific Website to Google Search Console via Service Account without OAuth popup.
     * Enforces least privilege and only marks Connected after real Search Analytics read check succeeds.
     *
     * @return array{ok: bool, property_url: ?string, connection: ?GscConnection, message: string}
     */
    public function connectWebsite(
        Website $website,
        User $actor,
        ?string $requestedPropertyUrl = null,
        ?string $ipAddress = null,
    ): array {
        $email = $this->clientEmail();
        if ($email === null) {
            return [
                'ok' => false,
                'property_url' => null,
                'connection' => null,
                'message' => 'Service Account belum dikonfigurasi oleh Administrator. Hubungi Admin untuk melengkapi pengaturan di menu Google Connection.',
            ];
        }

        $test = $this->testConnection();
        if (! $test['ok']) {
            $website->update([
                'gsc_connection_status' => 'error',
                'gsc_last_error' => $test['message'],
            ]);

            return [
                'ok' => false,
                'property_url' => null,
                'connection' => null,
                'message' => $test['message'],
            ];
        }

        $candidateUrls = array_values(array_filter(array_unique([
            trim((string) ($requestedPropertyUrl ?? '')),
            trim((string) ($website->gsc_property_url ?? '')),
            rtrim($website->base_url, '/').'/',
            'sc-domain:'.$website->domain,
            'https://www.'.$website->domain.'/',
        ])));

        $matchedSiteUrl = null;
        $matchedPermission = null;

        foreach ($candidateUrls as $candidate) {
            foreach ($test['properties'] as $prop) {
                if (strcasecmp($prop['siteUrl'], $candidate) === 0) {
                    $matchedSiteUrl = $prop['siteUrl'];
                    $matchedPermission = $prop['permissionLevel'];
                    break 2;
                }
            }
        }

        if ($matchedSiteUrl === null) {
            $msg = "Properti GSC untuk {$website->domain} belum dapat diakses oleh Service Account ({$email}). Tambahkan email tersebut pada Google Search Console → Settings → Users and permissions dengan hak akses Restricted (baca), lalu klik Periksa Koneksi kembali.";
            $website->update([
                'gsc_connection_status' => 'error',
                'gsc_last_error' => $msg,
            ]);

            return [
                'ok' => false,
                'property_url' => null,
                'connection' => null,
                'message' => $msg,
            ];
        }

        // Verify actual read access against Search Analytics API (lightweight rowLimit=1)
        try {
            $token = $this->getAccessToken();
            $endpoint = GscSitesClient::SITES_ENDPOINT.'/'.rawurlencode($matchedSiteUrl).'/searchAnalytics/query';
            $probe = Http::withToken($token)
                ->acceptJson()
                ->timeout(15)
                ->post($endpoint, [
                    'startDate' => now('America/Los_Angeles')->subDays(7)->toDateString(),
                    'endDate' => now('America/Los_Angeles')->subDays(2)->toDateString(),
                    'type' => 'web',
                    'rowLimit' => 1,
                ]);
        } catch (GscApiException|ConnectionException $e) {
            $msg = 'Gagal memverifikasi akses baca Search Analytics API: '.$e->getMessage();
            $website->update([
                'gsc_connection_status' => 'error',
                'gsc_last_error' => $msg,
            ]);

            return [
                'ok' => false,
                'property_url' => $matchedSiteUrl,
                'connection' => null,
                'message' => $msg,
            ];
        }

        if (! $probe->successful()) {
            $msg = $probe->status() === 403 || $probe->status() === 401
                ? "Izin baca Search Analytics API ditolak (HTTP {$probe->status()}) untuk properti {$matchedSiteUrl}. Pastikan email {$email} memiliki izin minimal Restricted/Full di GSC."
                : "Pengujian baca Search Analytics API gagal (HTTP {$probe->status()}).";

            $website->update([
                'gsc_connection_status' => 'error',
                'gsc_last_error' => $msg,
            ]);

            return [
                'ok' => false,
                'property_url' => $matchedSiteUrl,
                'connection' => null,
                'message' => $msg,
            ];
        }

        $connection = GscConnection::query()->updateOrCreate(
            [
                'website_id' => $website->id,
                'auth_mode' => 'service_account',
                'disconnected_at' => null,
            ],
            [
                'user_id' => $actor->id,
                'google_subject' => $email,
                'property_url' => $matchedSiteUrl,
                'encrypted_token' => [],
                'token_expires_at' => null,
                'connected_at' => now(),
                'disconnected_at' => null,
            ]
        );

        $website->update([
            'gsc_property_url' => $matchedSiteUrl,
            'gsc_property_type' => str_starts_with($matchedSiteUrl, 'sc-domain:') ? 'domain' : 'url_prefix',
            'gsc_auth_mode' => 'service_account',
            'gsc_connection_status' => 'connected',
            'gsc_connected_at' => now(),
            'gsc_last_error' => null,
            'verification_status' => WebsiteVerificationStatus::Verified,
            'verified_at' => now(),
        ]);

        $this->activityLogger->log(
            action: 'website.gsc_service_account_connected',
            actor: $actor,
            subject: $website,
            metadata: [
                'property_url' => $matchedSiteUrl,
                'permission_level' => $matchedPermission,
                'auth_mode' => 'service_account',
            ],
            ipAddress: $ipAddress,
        );

        return [
            'ok' => true,
            'property_url' => $matchedSiteUrl,
            'connection' => $connection,
            'message' => "Google Search Console berhasil terhubung via Service Account untuk properti {$matchedSiteUrl} (izin: {$matchedPermission}).",
        ];
    }

    /**
     * @return array{project_id: ?string, client_email: string, private_key: string, token_uri: string}|null
     */
    private function loadCredentials(): ?array
    {
        // 1. Environment / config source (raw JSON, base64 JSON, or private file path)
        $configured = trim((string) config('services.google.service_account_json', ''));
        if ($configured !== '') {
            $raw = $this->resolveConfiguredJsonString($configured);
            if ($raw !== null) {
                $parsed = $this->parseAndValidateJson($raw);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }

        // 2. Encrypted database setting configured by Admin
        $encrypted = ApplicationSetting::query()
            ->where('key', self::SETTING_ENCRYPTED_JSON_KEY)
            ->value('value');

        if (! is_string($encrypted) || trim($encrypted) === '') {
            return null;
        }

        try {
            $decrypted = Crypt::decryptString($encrypted);
        } catch (Throwable) {
            return null;
        }

        return $this->parseAndValidateJson($decrypted);
    }

    private function credentialSource(): string
    {
        $configured = trim((string) config('services.google.service_account_json', ''));
        if ($configured !== '' && $this->resolveConfiguredJsonString($configured) !== null) {
            return 'Environment / Private File';
        }

        $hasDb = ApplicationSetting::query()
            ->where('key', self::SETTING_ENCRYPTED_JSON_KEY)
            ->whereNotNull('value')
            ->exists();

        return $hasDb ? 'Encrypted Server Storage' : 'Belum Dikonfigurasi';
    }

    private function resolveConfiguredJsonString(string $configured): ?string
    {
        if (str_starts_with($configured, '{')) {
            return $configured;
        }

        // Reject any file path inside public/ directory so credentials are never publicly served
        $publicDir = realpath(public_path());
        $resolvedPath = realpath($configured);
        if ($resolvedPath !== false && is_file($resolvedPath) && is_readable($resolvedPath)) {
            if ($publicDir !== false && str_starts_with($resolvedPath, $publicDir)) {
                return null;
            }

            $contents = @file_get_contents($resolvedPath);

            return is_string($contents) ? $contents : null;
        }

        $decoded = base64_decode($configured, true);
        if (is_string($decoded) && str_starts_with(trim($decoded), '{')) {
            return $decoded;
        }

        return null;
    }

    /**
     * @return array{project_id: ?string, client_email: string, private_key: string, token_uri: string}|null
     */
    private function parseAndValidateJson(string $rawJson): ?array
    {
        try {
            $data = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($data)) {
            return null;
        }

        if (($data['type'] ?? null) !== 'service_account') {
            return null;
        }

        $clientEmail = trim((string) ($data['client_email'] ?? ''));
        $privateKey = (string) ($data['private_key'] ?? '');
        $tokenUri = trim((string) ($data['token_uri'] ?? self::TOKEN_ENDPOINT));

        if ($clientEmail === '' || ! str_contains($clientEmail, '@')) {
            return null;
        }

        if (! str_contains($privateKey, 'BEGIN PRIVATE KEY') && ! str_contains($privateKey, 'BEGIN RSA PRIVATE KEY')) {
            return null;
        }

        if (! str_starts_with($tokenUri, 'https://')) {
            $tokenUri = self::TOKEN_ENDPOINT;
        }

        return [
            'project_id' => isset($data['project_id']) ? trim((string) $data['project_id']) : null,
            'client_email' => $clientEmail,
            'private_key' => $privateKey,
            'token_uri' => $tokenUri,
        ];
    }

    /**
     * @param  array{project_id: ?string, client_email: string, private_key: string, token_uri: string}  $creds
     *
     * @throws GscApiException
     */
    private function buildSignedJwtAssertion(array $creds): string
    {
        $now = time();
        $header = $this->base64UrlEncode(json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
        ], JSON_THROW_ON_ERROR));

        $claims = $this->base64UrlEncode(json_encode([
            'iss' => $creds['client_email'],
            'scope' => self::READONLY_SCOPE,
            'aud' => $creds['token_uri'],
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $signingInput = "{$header}.{$claims}";
        $signature = '';
        $signed = @openssl_sign($signingInput, $signature, $creds['private_key'], OPENSSL_ALGO_SHA256);

        if (! $signed || $signature === '') {
            throw new GscApiException(
                'GSC_SERVICE_ACCOUNT_SIGNING_FAILED',
                'Gagal menandatangani JWT Service Account. Periksa validitas private key pada konfigurasi server.',
                500,
                false,
            );
        }

        return $signingInput.'.'.$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function tokenCacheKey(string $clientEmail): string
    {
        return 'gsc:service_account:token:'.hash('sha256', strtolower($clientEmail));
    }
}
