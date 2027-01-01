<?php

namespace App\Services\Google\OAuth;

use App\Enums\GscConnectionStatus;
use App\Enums\GscDataState;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Models\Company;
use App\Models\GscConnection;
use App\Models\GscSyncRun;
use App\Models\User;
use App\Models\Website;
use App\Services\ActivityLogger;
use App\Services\Google\SearchConsole\GscApiException;
use App\Services\Google\SearchConsole\GscSitesClient;
use App\Services\Google\SearchConsole\GscSyncService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GscConnectionService
{
    public function __construct(
        private readonly GoogleOAuthService $oauthService,
        private readonly GscSitesClient $sitesClient,
        private readonly GscSyncService $syncService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function activeConnection(?Company $company = null, ?Website $website = null): ?GscConnection
    {
        if ($website !== null && $website->gsc_connection_id !== null) {
            $linked = GscConnection::query()
                ->where('id', $website->gsc_connection_id)
                ->whereNull('disconnected_at')
                ->first();
            if ($linked !== null) {
                return $linked;
            }
        }

        $query = GscConnection::query()->whereNull('disconnected_at');

        if ($company !== null) {
            $query->where('company_id', $company->id);
        } elseif ($website !== null && $website->company_id !== null) {
            $query->where('company_id', $website->company_id);
        }

        return $query->latest('connected_at')->first();
    }

    /**
     * All active OAuth Google Accounts connected within a specific workspace (tenant-isolated).
     *
     * @return Collection<int, GscConnection>
     */
    public function workspaceOAuthConnections(?Company $company): Collection
    {
        $query = GscConnection::query()
            ->whereNull('disconnected_at')
            ->where('auth_mode', 'oauth');

        if ($company !== null) {
            $query->where('company_id', $company->id);
        }

        return $query->latest('connected_at')->get();
    }

    /**
     * Persist a newly authorized OAuth connection with server-side encrypted token.
     * Supports workspace-level multi-account connections without disturbing other tenants or accounts.
     *
     * @param  array<string, mixed>  $tokenPayload
     */
    public function storeNewConnection(
        User $actor,
        array $tokenPayload,
        ?string $ipAddress = null,
        ?Company $company = null,
        bool $keepOtherWorkspaceAccounts = false,
    ): GscConnection {
        $expiresIn = (int) ($tokenPayload['expires_in'] ?? 3600);
        $companyId = $company?->id ?? $actor->active_company_id;
        $googleSubject = isset($tokenPayload['google_subject']) ? (string) $tokenPayload['google_subject'] : null;
        $googleEmail = isset($tokenPayload['google_email']) ? strtolower(trim((string) $tokenPayload['google_email'])) : null;
        $googleName = isset($tokenPayload['google_name']) ? (string) $tokenPayload['google_name'] : null;

        $connection = DB::transaction(function () use (
            $actor,
            $tokenPayload,
            $expiresIn,
            $companyId,
            $googleSubject,
            $googleEmail,
            $googleName,
            $keepOtherWorkspaceAccounts
        ): GscConnection {
            // If same Google account already connected in this workspace, update it in place & preserve refresh_token if Google omitted it on re-auth
            if ($keepOtherWorkspaceAccounts && $companyId !== null && ($googleSubject || $googleEmail)) {
                $existing = GscConnection::query()
                    ->where('company_id', $companyId)
                    ->whereNull('disconnected_at')
                    ->where('auth_mode', 'oauth')
                    ->where(function ($q) use ($googleSubject, $googleEmail): void {
                        if ($googleSubject) {
                            $q->where('google_subject', $googleSubject);
                        }
                        if ($googleEmail) {
                            $q->orWhere('google_email', $googleEmail);
                        }
                    })
                    ->first();

                if ($existing !== null) {
                    $oldToken = is_array($existing->encrypted_token) ? $existing->encrypted_token : [];
                    $refreshToken = filled($tokenPayload['refresh_token'] ?? null)
                        ? (string) $tokenPayload['refresh_token']
                        : (string) ($oldToken['refresh_token'] ?? '');

                    $existing->update([
                        'user_id' => $actor->id,
                        'google_subject' => $googleSubject ?: $existing->google_subject,
                        'google_email' => $googleEmail ?: $existing->google_email,
                        'google_name' => $googleName ?: $existing->google_name,
                        'connection_status' => filled($existing->property_url)
                            ? GscConnectionStatus::Connected->value
                            : GscConnectionStatus::PropertyNotSelected->value,
                        'encrypted_token' => [
                            'access_token' => (string) $tokenPayload['access_token'],
                            'refresh_token' => $refreshToken !== '' ? $refreshToken : null,
                            'scope' => (string) ($tokenPayload['scope'] ?? GoogleOAuthService::READONLY_SCOPE),
                            'token_type' => (string) ($tokenPayload['token_type'] ?? 'Bearer'),
                        ],
                        'token_expires_at' => now()->addSeconds($expiresIn),
                        'connected_at' => now(),
                        'last_error_code' => null,
                        'last_error_message' => null,
                    ]);

                    return $existing->fresh();
                }
            }

            // Legacy global single-connection replacement ONLY when not in multi-account workspace mode
            if (! $keepOtherWorkspaceAccounts) {
                $disconnectQuery = GscConnection::query()->whereNull('disconnected_at');
                if ($companyId !== null) {
                    $disconnectQuery->where('company_id', $companyId);
                }
                $disconnectQuery->update(['disconnected_at' => now()]);
            }

            return GscConnection::query()->create([
                'company_id' => $companyId,
                'user_id' => $actor->id,
                'google_subject' => $googleSubject,
                'google_email' => $googleEmail,
                'google_name' => $googleName,
                'property_url' => null,
                'auth_mode' => 'oauth',
                'connection_status' => GscConnectionStatus::PropertyNotSelected->value,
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
            metadata: [
                'scope' => (string) ($tokenPayload['scope'] ?? GoogleOAuthService::READONLY_SCOPE),
                'google_email' => $connection->google_email,
                'has_refresh_token' => $connection->hasRefreshToken(),
            ],
            ipAddress: $ipAddress,
            companyId: $connection->company_id,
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
            'connection_status' => GscConnectionStatus::Connected->value,
            'last_error_code' => null,
            'last_error_message' => null,
        ]);

        $this->activityLogger->log(
            action: 'gsc.property_selected',
            actor: $actor,
            subject: $connection,
            metadata: ['property_url' => $siteUrl],
            ipAddress: $ipAddress,
            companyId: $connection->company_id,
        );

        return $connection->fresh();
    }

    /**
     * End-to-end verified connection of a Website to a Workspace Google Account & Property:
     * 1. Enforces tenant isolation between Website and GscConnection
     * 2. Verifies property exists in Google Sites API + reads true permissionLevel
     * 3. Runs a real Search Analytics test query BEFORE marking status as Connected
     * 4. Saves connection mapping and dispatches initial Search Console sync
     *
     * @return array{ok: bool, status: GscConnectionStatus, message: string, sync_run_id: ?int}
     */
    public function connectWebsiteToProperty(
        Website $website,
        GscConnection $connection,
        string $siteUrl,
        User $actor,
        ?string $ipAddress = null,
        bool $dispatchInitialSync = true,
    ): array {
        // Strict tenant boundary check
        if ($website->company_id !== null && $connection->company_id !== null && (int) $website->company_id !== (int) $connection->company_id) {
            return [
                'ok' => false,
                'status' => GscConnectionStatus::PermissionInsufficient,
                'message' => 'Akun Google ini bukan milik workspace website Anda.',
                'sync_run_id' => null,
            ];
        }

        $website->update([
            'gsc_connection_status' => GscConnectionStatus::TestingConnection->value,
            'gsc_last_error' => null,
        ]);

        try {
            $accessible = $this->sitesClient->listProperties($connection);
        } catch (GscApiException $exception) {
            $status = match ($exception->errorCode) {
                'OAUTH_ACCESS_REVOKED' => GscConnectionStatus::AccessRevoked,
                'OAUTH_REFRESH_TOKEN_MISSING', 'OAUTH_REFRESH_FAILED' => GscConnectionStatus::TokenExpired,
                'GSC_PERMISSION_DENIED' => GscConnectionStatus::PermissionInsufficient,
                default => GscConnectionStatus::GoogleApiUnavailable,
            };

            $website->update([
                'gsc_connection_status' => $status->value,
                'gsc_last_error' => $exception->getMessage(),
            ]);

            return [
                'ok' => false,
                'status' => $status,
                'message' => $exception->getMessage(),
                'sync_run_id' => null,
            ];
        }

        $matchedEntry = null;
        foreach ($accessible as $entry) {
            if (($entry['siteUrl'] ?? null) === $siteUrl) {
                $matchedEntry = $entry;
                break;
            }
        }

        if ($matchedEntry === null) {
            $msg = 'Properti yang dipilih tidak ditemukan pada akun Google ini. Pilih properti yang tersedia atau gunakan akun Google lain.';
            $website->update([
                'gsc_connection_status' => GscConnectionStatus::PropertyNotSelected->value,
                'gsc_last_error' => $msg,
            ]);

            return [
                'ok' => false,
                'status' => GscConnectionStatus::PropertyNotSelected,
                'message' => $msg,
                'sync_run_id' => null,
            ];
        }

        // Mandatory live API verification BEFORE declaring Connected
        $test = $this->sitesClient->testPropertyAccess($connection, $siteUrl);
        if (! $test['ok']) {
            $website->update([
                'gsc_connection_status' => $test['status']->value,
                'gsc_last_error' => $test['message'],
            ]);
            $connection->update([
                'connection_status' => $test['status']->value,
                'last_error_code' => $test['error_code'],
                'last_error_message' => $test['message'],
            ]);

            return [
                'ok' => false,
                'status' => $test['status'],
                'message' => $test['message'],
                'sync_run_id' => null,
            ];
        }

        $propertyType = str_starts_with(strtolower($siteUrl), 'sc-domain:') ? 'domain' : 'url_prefix';
        $permissionLevel = (string) ($matchedEntry['permissionLevel'] ?? 'siteRestrictedUser');

        DB::transaction(function () use ($website, $connection, $siteUrl, $propertyType, $permissionLevel): void {
            $connection->update([
                'company_id' => $connection->company_id ?? $website->company_id,
                'property_url' => $siteUrl,
                'connection_status' => GscConnectionStatus::Connected->value,
                'last_tested_at' => now(),
                'last_error_code' => null,
                'last_error_message' => null,
            ]);

            $website->update([
                'gsc_connection_id' => $connection->id,
                'gsc_property_url' => $siteUrl,
                'gsc_property_type' => $propertyType,
                'gsc_permission_level' => $permissionLevel,
                'gsc_auth_mode' => 'oauth',
                'gsc_connection_status' => GscConnectionStatus::Connected->value,
                'gsc_connected_at' => now(),
                'gsc_last_error' => null,
            ]);
        });

        $syncRunId = null;
        if ($dispatchInitialSync) {
            $syncRun = $this->triggerWebsiteSync($website->fresh(), $actor, $ipAddress, runSync: false);
            $syncRunId = $syncRun?->id;
        }

        $this->activityLogger->log(
            action: 'website.gsc_oauth_connected',
            actor: $actor,
            subject: $website,
            metadata: [
                'gsc_connection_id' => $connection->id,
                'google_email' => $connection->google_email,
                'property_url' => $siteUrl,
                'permission_level' => $permissionLevel,
                'initial_sync_run_id' => $syncRunId,
            ],
            ipAddress: $ipAddress,
            companyId: $website->company_id,
        );

        return [
            'ok' => true,
            'status' => GscConnectionStatus::Connected,
            'message' => "Google Search Console berhasil terhubung dan terverifikasi untuk properti {$siteUrl}.",
            'sync_run_id' => $syncRunId,
        ];
    }

    /**
     * Dispatch Search Analytics sync for a connected Website using its mapped property.
     */
    public function triggerWebsiteSync(
        Website $website,
        ?User $actor = null,
        ?string $ipAddress = null,
        bool $runSync = false,
    ): ?GscSyncRun {
        $connection = $this->activeConnection($website->company, $website);
        if ($connection === null || blank($website->gsc_property_url)) {
            return null;
        }

        // Ensure connection property_url reflects website property for this sync run
        $connectionForSync = clone $connection;
        $connectionForSync->property_url = (string) $website->gsc_property_url;

        $startDate = now('America/Los_Angeles')->subDays(30)->toDateString();
        $endDate = now('America/Los_Angeles')->subDays(2)->toDateString();

        $syncRun = $this->syncService->requestSync(
            connection: $connectionForSync,
            reportType: GscReportType::Web,
            preset: GscDimensionPreset::PagePerformance,
            startDate: $startDate,
            endDate: $endDate,
            dataState: GscDataState::Final,
            actor: $actor,
            runSync: $runSync,
            ipAddress: $ipAddress,
            websiteId: $website->id,
        );

        // Also queue query performance sync for Keyword Inventory & Search Queries
        $this->syncService->requestSync(
            connection: $connectionForSync,
            reportType: GscReportType::Web,
            preset: GscDimensionPreset::QueryPerformance,
            startDate: $startDate,
            endDate: $endDate,
            dataState: GscDataState::Final,
            actor: $actor,
            runSync: $runSync,
            ipAddress: $ipAddress,
            websiteId: $website->id,
        );

        // Queue daily overview trend sync so the SEO Overview organic chart stays populated
        $this->syncService->requestSync(
            connection: $connectionForSync,
            reportType: GscReportType::Web,
            preset: GscDimensionPreset::DailyOverview,
            startDate: $startDate,
            endDate: $endDate,
            dataState: GscDataState::Final,
            actor: $actor,
            runSync: $runSync,
            ipAddress: $ipAddress,
            websiteId: $website->id,
        );

        // Queue combined query+page mapping so Own Pages populate automatically in Keyword Inventory
        $this->syncService->requestSync(
            connection: $connectionForSync,
            reportType: GscReportType::Web,
            preset: GscDimensionPreset::QueryPagePerformance,
            startDate: $startDate,
            endDate: $endDate,
            dataState: GscDataState::Final,
            actor: $actor,
            runSync: $runSync,
            ipAddress: $ipAddress,
            websiteId: $website->id,
        );

        return $syncRun;
    }

    /**
     * Disconnect a Website from GSC while preserving all historical GSC performance rows.
     * Optionally disconnects/revokes the underlying Google Account token if requested or unused.
     */
    public function disconnectWebsite(
        Website $website,
        User $actor,
        bool $disconnectGoogleAccount = false,
        bool $revokeAtGoogle = true,
        ?string $ipAddress = null,
    ): bool {
        $connection = $website->gscConnection;
        $oldProperty = $website->gsc_property_url;

        $website->update([
            'gsc_connection_id' => null,
            'gsc_property_url' => null,
            'gsc_permission_level' => null,
            'gsc_connection_status' => GscConnectionStatus::NotConnected->value,
            'gsc_last_error' => null,
        ]);

        $revoked = false;
        if ($disconnectGoogleAccount && $connection !== null && $connection->isConnected()) {
            $stillUsedElsewhere = Website::query()
                ->where('gsc_connection_id', $connection->id)
                ->where('id', '!=', $website->id)
                ->exists();

            if (! $stillUsedElsewhere) {
                $revoked = $this->disconnect($connection, $actor, $revokeAtGoogle, $ipAddress);
            }
        }

        $this->activityLogger->log(
            action: 'website.gsc_disconnected',
            actor: $actor,
            subject: $website,
            metadata: [
                'previous_property_url' => $oldProperty,
                'account_disconnected' => $disconnectGoogleAccount,
                'revoked_at_google' => $revoked,
                'historical_data_preserved' => true,
            ],
            ipAddress: $ipAddress,
            companyId: $website->company_id,
        );

        return $revoked;
    }

    /**
     * Disconnect GSC account, wipe local encrypted token, preserve historical data, and optionally revoke at Google.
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
            'connection_status' => GscConnectionStatus::NotConnected->value,
            'disconnected_at' => now(),
        ]);

        $connection->websites()->update([
            'gsc_connection_id' => null,
            'gsc_connection_status' => GscConnectionStatus::NotConnected->value,
        ]);

        $this->activityLogger->log(
            action: 'gsc.disconnected',
            actor: $actor,
            subject: $connection,
            metadata: [
                'property_url' => $connection->property_url,
                'google_email' => $connection->google_email,
                'revoked_at_google' => $revoked,
            ],
            ipAddress: $ipAddress,
            companyId: $connection->company_id,
        );

        return $revoked;
    }
}
