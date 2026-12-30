<?php

namespace App\Services\Google\OAuth;

use App\Models\ApplicationSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class GoogleIntegrationConfigService
{
    public const KEY_CLIENT_ID = 'google_oauth_client_id';

    public const KEY_CLIENT_SECRET_ENC = 'google_oauth_client_secret_enc';

    public const KEY_REDIRECT_URI = 'google_oauth_redirect_uri';

    public const KEY_LAST_ERROR = 'google_oauth_last_error';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function clientId(): string
    {
        $fromConfig = trim((string) config('services.google.client_id', ''));
        if ($fromConfig !== '') {
            return $fromConfig;
        }

        return trim((string) $this->readSetting(self::KEY_CLIENT_ID, ''));
    }

    public function clientSecret(): string
    {
        $fromConfig = trim((string) config('services.google.client_secret', ''));
        if ($fromConfig !== '') {
            return $fromConfig;
        }

        $encrypted = (string) $this->readSetting(self::KEY_CLIENT_SECRET_ENC, '');
        if ($encrypted === '') {
            return '';
        }

        try {
            return trim((string) Crypt::decryptString($encrypted));
        } catch (Throwable) {
            return '';
        }
    }

    public function redirectUri(): string
    {
        $fromConfig = trim((string) config('services.google.redirect', ''));
        if ($fromConfig !== '') {
            return $fromConfig;
        }

        $fromDb = trim((string) $this->readSetting(self::KEY_REDIRECT_URI, ''));
        if ($fromDb !== '') {
            return $fromDb;
        }

        return '';
    }

    public function expectedRedirectUri(): string
    {
        return rtrim((string) config('app.url', ''), '/').'/google/callback';
    }

    /**
     * Platform status for Master Admin:
     * not_configured | configuration_incomplete | connection_error | ready
     *
     * @return array{
     *     status: string,
     *     label: string,
     *     badge: string,
     *     client_id_masked: string,
     *     has_client_id: bool,
     *     has_client_secret: bool,
     *     redirect_uri: string,
     *     expected_redirect_uri: string,
     *     redirect_uri_valid: bool,
     *     redirect_uri_matches_app: bool,
     *     source: string,
     *     last_error: ?string,
     *     scopes: list<string>
     * }
     */
    public function statusSummary(): array
    {
        $clientId = $this->clientId();
        $clientSecret = $this->clientSecret();
        $redirectUri = $this->redirectUri();
        $expectedRedirect = $this->expectedRedirectUri();
        $lastError = $this->readSetting(self::KEY_LAST_ERROR);

        $hasId = $clientId !== '';
        $hasSecret = $clientSecret !== '';
        $hasRedirect = $redirectUri !== '';
        $redirectValid = $hasRedirect && filter_var($redirectUri, FILTER_VALIDATE_URL) !== false;
        $redirectMatchesApp = $redirectValid && strcasecmp(rtrim($redirectUri, '/'), rtrim($expectedRedirect, '/')) === 0;

        $envBacked = trim((string) config('services.google.client_id', '')) !== ''
            || trim((string) config('services.google.client_secret', '')) !== '';

        if (! $hasId && ! $hasSecret) {
            $status = 'not_configured';
            $label = 'Not Configured';
            $badge = 'neutral';
        } elseif (! $hasId || ! $hasSecret || ! $hasRedirect) {
            $status = 'configuration_incomplete';
            $label = 'Configuration Incomplete';
            $badge = 'warning';
        } elseif (! $redirectValid || filled($lastError)) {
            $status = 'connection_error';
            $label = 'Connection Error';
            $badge = 'fail';
        } else {
            $status = 'ready';
            $label = 'Ready';
            $badge = 'pass';
        }

        return [
            'status' => $status,
            'label' => $label,
            'badge' => $badge,
            'client_id_masked' => $this->maskClientId($clientId),
            'has_client_id' => $hasId,
            'has_client_secret' => $hasSecret,
            'redirect_uri' => $redirectUri,
            'expected_redirect_uri' => $expectedRedirect,
            'redirect_uri_valid' => $redirectValid,
            'redirect_uri_matches_app' => $redirectMatchesApp,
            'source' => $envBacked ? 'environment (.env)' : ($hasId ? 'encrypted database' : 'none'),
            'last_error' => is_string($lastError) && trim($lastError) !== '' ? trim($lastError) : null,
            'scopes' => [
                GoogleOAuthService::READONLY_SCOPE,
                'openid',
                'email',
            ],
        ];
    }

    public function isReady(): bool
    {
        return $this->clientId() !== ''
            && $this->clientSecret() !== ''
            && $this->redirectUri() !== ''
            && filter_var($this->redirectUri(), FILTER_VALIDATE_URL) !== false;
    }

    public function savePlatformConfig(
        string $clientId,
        ?string $clientSecret,
        string $redirectUri,
        User $actor,
        ?string $ipAddress = null,
    ): void {
        $this->writeSetting(self::KEY_CLIENT_ID, trim($clientId), $actor);
        $this->writeSetting(self::KEY_REDIRECT_URI, trim($redirectUri), $actor);

        if ($clientSecret !== null && trim($clientSecret) !== '') {
            $this->writeSetting(self::KEY_CLIENT_SECRET_ENC, Crypt::encryptString(trim($clientSecret)), $actor);
        }

        $this->writeSetting(self::KEY_LAST_ERROR, null, $actor);

        $this->activityLogger->log(
            action: 'master_admin.google_oauth_config_updated',
            actor: $actor,
            metadata: [
                'has_client_id' => trim($clientId) !== '',
                'secret_updated' => $clientSecret !== null && trim($clientSecret) !== '',
                'redirect_uri' => trim($redirectUri),
            ],
            ipAddress: $ipAddress,
            isPlatformEvent: true,
        );
    }

    public function recordPlatformError(?string $message): void
    {
        $this->writeSetting(self::KEY_LAST_ERROR, $message ? mb_substr(trim($message), 0, 500) : null, null);
    }

    private function readSetting(string $key, mixed $default = null): mixed
    {
        try {
            $row = ApplicationSetting::query()->where('key', $key)->first();

            return $row?->value ?? $default;
        } catch (Throwable) {
            return $default;
        }
    }

    private function writeSetting(string $key, ?string $value, ?User $actor): void
    {
        ApplicationSetting::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'type' => 'string',
                'updated_by' => $actor?->id,
            ]
        );
    }

    private function maskClientId(string $clientId): string
    {
        if ($clientId === '') {
            return '';
        }
        if (strlen($clientId) <= 14) {
            return str_repeat('•', max(4, strlen($clientId) - 4)).substr($clientId, -4);
        }

        return substr($clientId, 0, 8).'••••••'.substr($clientId, -18);
    }
}
