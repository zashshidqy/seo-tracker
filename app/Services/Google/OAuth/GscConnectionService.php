<?php

namespace App\Services\Google\OAuth;

use App\Models\GscConnection;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Google\SearchConsole\GscApiException;
use App\Services\Google\SearchConsole\GscSitesClient;
use Illuminate\Support\Facades\DB;

class GscConnectionService
{
    public function __construct(
        private readonly GoogleOAuthService $oauthService,
        private readonly GscSitesClient $sitesClient,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function activeConnection(): ?GscConnection
    {
        return GscConnection::query()
            ->whereNull('disconnected_at')
            ->latest('connected_at')
            ->first();
    }

    /**
     * Persist a newly authorized OAuth connection with server-side encrypted token.
     * MVP uses a single active connection at a time.
     *
     * @param  array<string, mixed>  $tokenPayload
     */
    public function storeNewConnection(User $actor, array $tokenPayload, ?string $ipAddress = null): GscConnection
    {
        $expiresIn = (int) ($tokenPayload['expires_in'] ?? 3600);

        $connection = DB::transaction(function () use ($actor, $tokenPayload, $expiresIn): GscConnection {
            GscConnection::query()
                ->whereNull('disconnected_at')
                ->update([
                    'disconnected_at' => now(),
                ]);

            return GscConnection::query()->create([
                'user_id' => $actor->id,
                'google_subject' => null,
                'property_url' => null,
                'encrypted_token' => [
                    'access_token' => (string) $tokenPayload['access_token'],
                    'refresh_token' => $tokenPayload['refresh_token'] ?? null,
                    'scope' => (string) ($tokenPayload['scope'] ?? GoogleOAuthService::READONLY_SCOPE),
                    'token_type' => (string) ($tokenPayload['token_type'] ?? 'Bearer'),
                ],
                'token_expires_at' => now()->addSeconds($expiresIn),
                'connected_at' => now(),
                'disconnected_at' => null,
            ]);
        });

        $this->activityLogger->log(
            action: 'gsc.connected',
            actor: $actor,
            subject: $connection,
            metadata: ['scope' => (string) ($tokenPayload['scope'] ?? GoogleOAuthService::READONLY_SCOPE)],
            ipAddress: $ipAddress
        );

        return $connection;
    }

    /**
     * Verify the selected property exists in Google Sites API before saving verbatim.
     *
     * @throws GscApiException
     */
    public function selectProperty(
        GscConnection $connection,
        string $siteUrl,
        User $actor,
        ?string $ipAddress = null
    ): GscConnection {
        $accessible = $this->sitesClient->listProperties($connection);
        $allowedUrls = array_column($accessible, 'siteUrl');

        if (! in_array($siteUrl, $allowedUrls, true)) {
            throw new GscApiException(
                'GSC_PROPERTY_FORBIDDEN',
                'Properti yang dipilih tidak tersedia atau tidak diizinkan untuk akun Google ini.',
                403,
                false
            );
        }

        $connection->update([
            'property_url' => $siteUrl,
        ]);

        $this->activityLogger->log(
            action: 'gsc.property_selected',
            actor: $actor,
            subject: $connection,
            metadata: ['property_url' => $siteUrl],
            ipAddress: $ipAddress
        );

        return $connection->fresh();
    }

    /**
     * Disconnect GSC, wipe local encrypted token, and optionally revoke at Google.
     */
    public function disconnect(
        GscConnection $connection,
        User $actor,
        bool $revokeAtGoogle = true,
        ?string $ipAddress = null
    ): bool {
        $revoked = false;

        if ($revokeAtGoogle && is_array($connection->encrypted_token)) {
            $tokenToRevoke = (string) ($connection->encrypted_token['refresh_token'] ?? $connection->encrypted_token['access_token'] ?? '');
            if ($tokenToRevoke !== '') {
                $revoked = $this->oauthService->revokeToken($tokenToRevoke);
            }
        }

        $connection->update([
            'encrypted_token' => [],
            'token_expires_at' => null,
            'disconnected_at' => now(),
        ]);

        $this->activityLogger->log(
            action: 'gsc.disconnected',
            actor: $actor,
            subject: $connection,
            metadata: [
                'property_url' => $connection->property_url,
                'revoked_at_google' => $revoked,
            ],
            ipAddress: $ipAddress
        );

        return $revoked;
    }
}
