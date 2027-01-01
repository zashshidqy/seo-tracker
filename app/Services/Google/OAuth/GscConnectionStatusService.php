<?php

namespace App\Services\Google\OAuth;

use App\Enums\GscConnectionStatus;
use App\Models\Company;
use App\Models\GscConnection;
use App\Models\Website;
use Illuminate\Support\Carbon;

/**
 * Single Source of Truth for Google Search Console Connection Status across:
 * - Topbar badge
 * - Dashboard summary
 * - Website Overview & Unified Website Setup Wizard
 * - GSC Performance & Keyword Inventory
 *
 * Never fabricates a green Connected state or local user email as Google identity.
 */
class GscConnectionStatusService
{
    /**
     * @return array{
     *     status: GscConnectionStatus,
     *     connected: bool,
     *     label: string,
     *     topbar_label: string,
     *     badge_variant: string,
     *     icon: string,
     *     google_email: ?string,
     *     property_url: ?string,
     *     permission_label: ?string,
     *     last_synced_at: ?Carbon,
     *     last_error: ?string,
     *     needs_reconnect: bool,
     *     connection: ?GscConnection
     * }
     */
    public function resolve(?Website $website = null, ?Company $company = null): array
    {
        // 1. Website-scoped evaluation (primary when a website is active/selected)
        if ($website !== null) {
            return $this->resolveForWebsite($website);
        }

        // 2. Company / legacy global fallback when no website is selected yet
        $query = GscConnection::query()->whereNull('disconnected_at');
        if ($company !== null) {
            $query->where('company_id', $company->id);
        }
        $connection = $query->latest('connected_at')->first();

        if ($connection === null) {
            return $this->formatState(GscConnectionStatus::NotConnected);
        }

        return $this->resolveFromConnection($connection, null);
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveForWebsite(Website $website): array
    {
        $website->loadMissing('gscConnection');
        $rawStatus = $website->gscStatusEnum();
        $connection = $website->gscConnection;

        // Manual CSV mode is explicitly distinct from live Google API Connected
        if ($website->gsc_connection_status === 'manual_csv') {
            return [
                'status' => GscConnectionStatus::NotConnected,
                'connected' => false,
                'label' => 'Manual CSV Import',
                'topbar_label' => 'GSC: Manual CSV',
                'badge_variant' => 'warning',
                'icon' => 'bi-file-earmark-spreadsheet',
                'google_email' => null,
                'property_url' => $website->gsc_property_url,
                'permission_label' => null,
                'last_synced_at' => $website->gsc_last_synced_at,
                'last_error' => $website->gsc_last_error,
                'needs_reconnect' => false,
                'connection' => $connection,
            ];
        }

        // If website has an explicit auth/API error status, report it honestly
        if (in_array($rawStatus, [
            GscConnectionStatus::TokenExpired,
            GscConnectionStatus::AccessRevoked,
            GscConnectionStatus::PermissionInsufficient,
            GscConnectionStatus::SyncError,
            GscConnectionStatus::GoogleApiUnavailable,
            GscConnectionStatus::AuthorizationRequired,
        ], true)) {
            return $this->formatState(
                status: $rawStatus,
                connection: $connection,
                propertyUrl: $website->gsc_property_url,
                permissionLabel: $website->gscPermissionLabel(),
                lastSyncedAt: $website->gsc_last_synced_at,
                lastError: $website->gsc_last_error ?: $connection?->last_error_message,
            );
        }

        // Website marked connected: verify underlying connection record is truly active and healthy
        if ($rawStatus === GscConnectionStatus::Connected && filled($website->gsc_property_url)) {
            if ($connection !== null) {
                if (! $connection->isConnected()) {
                    return $this->formatState(
                        status: GscConnectionStatus::NotConnected,
                        propertyUrl: $website->gsc_property_url,
                        lastSyncedAt: $website->gsc_last_synced_at,
                        lastError: 'Koneksi akun Google telah diputus. Hubungkan kembali untuk melanjutkan sinkronisasi.',
                    );
                }

                $connStatus = $connection->statusEnum();
                if ($connStatus !== GscConnectionStatus::Connected) {
                    return $this->formatState(
                        status: $connStatus,
                        connection: $connection,
                        propertyUrl: $website->gsc_property_url,
                        permissionLabel: $website->gscPermissionLabel(),
                        lastSyncedAt: $website->gsc_last_synced_at,
                        lastError: $connection->last_error_message ?: $website->gsc_last_error,
                    );
                }

                if ($connection->isOAuth() && ! $connection->hasRefreshToken() && $connection->token_expires_at !== null && $connection->token_expires_at->isPast()) {
                    return $this->formatState(
                        status: GscConnectionStatus::TokenExpired,
                        connection: $connection,
                        propertyUrl: $website->gsc_property_url,
                        permissionLabel: $website->gscPermissionLabel(),
                        lastSyncedAt: $website->gsc_last_synced_at,
                        lastError: 'Sesi Google telah kedaluwarsa. Hubungkan ulang akun Google Anda.',
                    );
                }
            }

            return $this->formatState(
                status: GscConnectionStatus::Connected,
                connection: $connection,
                propertyUrl: $website->gsc_property_url,
                permissionLabel: $website->gscPermissionLabel(),
                lastSyncedAt: $website->gsc_last_synced_at ?? $connection?->last_synced_at,
                lastError: $website->gsc_last_error,
            );
        }

        // Website not yet connected to a property — check if workspace already has an active Google account waiting for property selection
        if ($connection !== null && $connection->isConnected() && blank($website->gsc_property_url)) {
            return $this->formatState(
                status: GscConnectionStatus::PropertyNotSelected,
                connection: $connection,
                lastError: $website->gsc_last_error,
            );
        }

        return $this->formatState(
            status: GscConnectionStatus::NotConnected,
            lastError: $website->gsc_last_error,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveFromConnection(GscConnection $connection, ?Website $website): array
    {
        if (! $connection->isConnected()) {
            return $this->formatState(GscConnectionStatus::NotConnected);
        }

        $connStatus = $connection->statusEnum();
        if (in_array($connStatus, [
            GscConnectionStatus::TokenExpired,
            GscConnectionStatus::AccessRevoked,
            GscConnectionStatus::PermissionInsufficient,
            GscConnectionStatus::SyncError,
            GscConnectionStatus::GoogleApiUnavailable,
            GscConnectionStatus::AuthorizationRequired,
        ], true)) {
            return $this->formatState(
                status: $connStatus,
                connection: $connection,
                propertyUrl: $connection->property_url,
                lastSyncedAt: $connection->last_synced_at,
                lastError: $connection->last_error_message,
            );
        }

        if ($connection->isOAuth() && ! $connection->hasRefreshToken() && $connection->token_expires_at !== null && $connection->token_expires_at->isPast()) {
            return $this->formatState(
                status: GscConnectionStatus::TokenExpired,
                connection: $connection,
                propertyUrl: $connection->property_url,
                lastSyncedAt: $connection->last_synced_at,
                lastError: 'Sesi Google kedaluwarsa. Hubungkan ulang akun Google Anda.',
            );
        }

        if (blank($connection->property_url)) {
            return $this->formatState(
                status: GscConnectionStatus::PropertyNotSelected,
                connection: $connection,
            );
        }

        return $this->formatState(
            status: GscConnectionStatus::Connected,
            connection: $connection,
            propertyUrl: $connection->property_url,
            permissionLabel: $website?->gscPermissionLabel(),
            lastSyncedAt: $connection->last_synced_at,
            lastError: $connection->last_error_message,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function formatState(
        GscConnectionStatus $status,
        ?GscConnection $connection = null,
        ?string $propertyUrl = null,
        ?string $permissionLabel = null,
        ?Carbon $lastSyncedAt = null,
        ?string $lastError = null,
    ): array {
        $isConnected = $status === GscConnectionStatus::Connected && filled($propertyUrl);

        $topbarLabel = match ($status) {
            GscConnectionStatus::Connected => 'GSC: Terhubung',
            GscConnectionStatus::PropertyNotSelected => 'GSC: Pilih Properti',
            GscConnectionStatus::TokenExpired => 'GSC: Token Kedaluwarsa',
            GscConnectionStatus::AccessRevoked => 'GSC: Akses Dicabut',
            GscConnectionStatus::PermissionInsufficient => 'GSC: Izin Kurang',
            GscConnectionStatus::SyncError => 'GSC: Sync Error',
            GscConnectionStatus::GoogleApiUnavailable => 'GSC: API Gangguan',
            GscConnectionStatus::Connecting, GscConnectionStatus::TestingConnection => 'GSC: Memeriksa...',
            GscConnectionStatus::AuthorizationRequired => 'GSC: Perlu Otorisasi',
            GscConnectionStatus::NotConnected => 'GSC: Belum Terhubung',
        };

        $icon = match ($status) {
            GscConnectionStatus::Connected => 'bi-check-circle-fill',
            GscConnectionStatus::NotConnected => 'bi-plug',
            default => 'bi-exclamation-triangle-fill',
        };

        $sanitizedError = $this->sanitizeErrorMessage($lastError);

        return [
            'status' => $status,
            'connected' => $isConnected,
            'label' => $status->label(),
            'topbar_label' => $topbarLabel,
            'badge_variant' => $status->badgeVariant(),
            'icon' => $icon,
            // Strictly REAL OAuth Google identity — NEVER fabricated from local user email!
            'google_email' => $connection?->verifiedGoogleEmail(),
            'property_url' => $propertyUrl,
            'permission_label' => $permissionLabel,
            'last_synced_at' => $lastSyncedAt,
            'last_error' => $sanitizedError,
            'needs_reconnect' => $status->needsReconnect(),
            'connection' => $connection,
        ];
    }

    private function sanitizeErrorMessage(?string $message): ?string
    {
        if (blank($message)) {
            return null;
        }

        $clean = (string) preg_replace(
            [
                '/ya29\.[A-Za-z0-9\-_.]+/i',
                '/1\/\/[A-Za-z0-9\-_.]+/i',
                '/GOCSPX-[A-Za-z0-9\-_.]+/i',
                '/Bearer\s+[A-Za-z0-9\-_.]+/i',
            ],
            '[REDACTED]',
            $message
        );

        return trim($clean);
    }
}
