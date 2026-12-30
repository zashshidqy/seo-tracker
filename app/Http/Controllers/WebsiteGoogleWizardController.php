<?php

namespace App\Http\Controllers;

use App\Enums\GscConnectionStatus;
use App\Models\GscConnection;
use App\Models\GscSyncRun;
use App\Models\Website;
use App\Services\Google\OAuth\GoogleIntegrationConfigService;
use App\Services\Google\OAuth\GoogleOAuthService;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\Google\SearchConsole\GscApiException;
use App\Services\Google\SearchConsole\GscPropertyMatcher;
use App\Services\Google\SearchConsole\GscSitesClient;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WebsiteGoogleWizardController extends Controller
{
    public function __construct(
        private readonly WebsiteAccessService $accessService,
        private readonly GoogleIntegrationConfigService $platformConfig,
        private readonly GoogleOAuthService $oauthService,
        private readonly GscConnectionService $connectionService,
        private readonly GscSitesClient $sitesClient,
        private readonly GscPropertyMatcher $propertyMatcher,
    ) {}

    public function show(Request $request, Website $website): View
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);
        Gate::authorize('connect', GscConnection::class);

        $website->loadMissing('company', 'gscConnection');
        $workspaceAccounts = $this->connectionService->workspaceOAuthConnections($website->company);

        $requestedStep = (int) $request->query('step', 0);
        $selectedConnectionId = (int) $request->query('connection_id', $website->gsc_connection_id ?? 0);
        $selectedConnection = $workspaceAccounts->firstWhere('id', $selectedConnectionId)
            ?? $workspaceAccounts->first();

        // Auto-select appropriate step if not explicitly requested
        if ($requestedStep < 1 || $requestedStep > 4) {
            if ($website->isGscConnected() && $selectedConnection !== null) {
                $step = 4;
            } elseif ($selectedConnection !== null) {
                $step = 2;
            } else {
                $step = 1;
            }
        } else {
            $step = $requestedStep;
        }

        if ($step >= 2 && $step <= 3 && $selectedConnection === null) {
            $step = 1;
        }

        $matchedProperties = ['matching' => [], 'other' => [], 'recommended_url' => null];
        $propertiesError = null;
        $propertiesErrorStatus = null;

        if ($step === 2 && $selectedConnection !== null) {
            try {
                $rawProperties = $this->sitesClient->listProperties($selectedConnection);
                $matchedProperties = $this->propertyMatcher->matchForWebsite($website, $rawProperties);
            } catch (GscApiException $exception) {
                $propertiesError = $exception->getMessage();
                $propertiesErrorStatus = match ($exception->errorCode) {
                    'OAUTH_ACCESS_REVOKED' => GscConnectionStatus::AccessRevoked,
                    'OAUTH_REFRESH_TOKEN_MISSING', 'OAUTH_REFRESH_FAILED' => GscConnectionStatus::TokenExpired,
                    'GSC_PERMISSION_DENIED' => GscConnectionStatus::PermissionInsufficient,
                    default => GscConnectionStatus::GoogleApiUnavailable,
                };
            }
        }

        $latestSyncRun = GscSyncRun::query()
            ->where(function ($q) use ($website): void {
                $q->where('website_id', $website->id);
                if (filled($website->gsc_property_url)) {
                    $q->orWhere('property_url', $website->gsc_property_url);
                }
            })
            ->latest('id')
            ->first();

        $oauthReady = $this->platformConfig->isReady();
        $originMismatch = $oauthReady && ! $this->oauthService->isSameOriginAsRedirect($request->getSchemeAndHttpHost());

        return view('websites.google-wizard', [
            'website' => $website,
            'step' => $step,
            'oauthReady' => $oauthReady,
            'originMismatch' => $originMismatch,
            'workspaceAccounts' => $workspaceAccounts,
            'selectedConnection' => $selectedConnection,
            'matchedProperties' => $matchedProperties,
            'propertiesError' => $propertiesError,
            'propertiesErrorStatus' => $propertiesErrorStatus,
            'verifyResult' => $request->session()->get('gsc_wizard_verify_result'),
            'latestSyncRun' => $latestSyncRun,
        ]);
    }

    /**
     * Step 2 -> Step 3 -> Step 4: Verify selected property with live Search Analytics test & save connection.
     */
    public function connectProperty(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);
        Gate::authorize('connect', GscConnection::class);

        $validated = $request->validate([
            'connection_id' => ['required', 'integer', 'exists:gsc_connections,id'],
            'property_url' => ['required', 'string', 'max:255'],
        ]);

        $connection = GscConnection::query()
            ->where('id', (int) $validated['connection_id'])
            ->whereNull('disconnected_at')
            ->firstOrFail();

        Gate::authorize('selectProperty', $connection);

        $result = $this->connectionService->connectWebsiteToProperty(
            website: $website,
            connection: $connection,
            siteUrl: trim((string) $validated['property_url']),
            actor: $request->user(),
            ipAddress: $request->ip(),
            dispatchInitialSync: true,
        );

        if (! $result['ok']) {
            return redirect()
                ->route('websites.google.wizard', [
                    'website' => $website,
                    'step' => 3,
                    'connection_id' => $connection->id,
                ])
                ->with('gsc_wizard_verify_result', [
                    'ok' => false,
                    'status_label' => $result['status']->label(),
                    'status_badge' => $result['status']->badgeVariant(),
                    'needs_reconnect' => $result['status']->needsReconnect(),
                    'property_url' => trim((string) $validated['property_url']),
                    'message' => $result['message'],
                ])
                ->with('error', $result['message']);
        }

        return redirect()
            ->route('websites.google.wizard', [
                'website' => $website,
                'step' => 4,
                'connection_id' => $connection->id,
            ])
            ->with('status', $result['message']);
    }

    /**
     * Run live API test for an already-connected website and update its honest status.
     */
    public function test(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);
        Gate::authorize('connect', GscConnection::class);

        $connection = $this->connectionService->activeConnection($website->company, $website);
        if ($connection === null || blank($website->gsc_property_url)) {
            return redirect()
                ->route('websites.show', ['website' => $website, 'step' => 'gsc'])
                ->with('error', 'Website ini belum terhubung ke properti Google Search Console.');
        }

        Gate::authorize('test', $connection);

        $result = $this->sitesClient->testPropertyAccess($connection, (string) $website->gsc_property_url);

        $website->update([
            'gsc_connection_status' => $result['status']->value,
            'gsc_last_error' => $result['ok'] ? null : $result['message'],
        ]);

        $connection->update([
            'connection_status' => $result['status']->value,
            'last_tested_at' => now(),
            'last_error_code' => $result['error_code'],
            'last_error_message' => $result['ok'] ? null : $result['message'],
        ]);

        return redirect()
            ->route('websites.show', ['website' => $website, 'step' => 'gsc'])
            ->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    /**
     * Manual GSC sync trigger for a connected website (available to Admin, Company Admin, and SEO Staff).
     */
    public function sync(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canAccess($request->user(), $website), 403);

        $connection = $this->connectionService->activeConnection($website->company, $website);
        Gate::authorize('sync', [GscConnection::class, $connection]);

        if ($connection === null || blank($website->gsc_property_url)) {
            return redirect()
                ->route('websites.show', ['website' => $website, 'step' => 'gsc'])
                ->with('error', 'Hubungkan Google Search Console terlebih dahulu sebelum menjalankan sinkronisasi.');
        }

        $syncRun = $this->connectionService->triggerWebsiteSync(
            website: $website,
            actor: $request->user(),
            ipAddress: $request->ip(),
            runSync: false,
        );

        if ($syncRun === null) {
            return redirect()
                ->route('websites.show', ['website' => $website, 'step' => 'gsc'])
                ->with('error', 'Tidak dapat memulai sinkronisasi Search Console. Periksa status koneksi Google Anda.');
        }

        return redirect()
            ->route('websites.show', ['website' => $website, 'step' => 'gsc'])
            ->with('status', 'Sinkronisasi Google Search Console telah dimasukkan ke antrean (Queued). Data Search Console biasanya memiliki jeda pembaruan 1–2 hari dari Google.');
    }

    /**
     * Disconnect website from GSC safely without deleting historical GSC data.
     */
    public function disconnect(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);
        Gate::authorize('connect', GscConnection::class);

        $disconnectAccount = $request->boolean('disconnect_account', false);
        $revokeGoogle = $request->boolean('revoke_google', true);

        $revoked = $this->connectionService->disconnectWebsite(
            website: $website,
            actor: $request->user(),
            disconnectGoogleAccount: $disconnectAccount,
            revokeAtGoogle: $revokeGoogle,
            ipAddress: $request->ip(),
        );

        $msg = $disconnectAccount
            ? ($revoked
                ? 'Koneksi Google Search Console diputus dan izin akun Google telah dicabut. Data historis performa tetap disimpan.'
                : 'Koneksi Google Search Console diputus dan token lokal dihapus. Data historis performa tetap disimpan.')
            : 'Website diputuskan dari properti Google Search Console. Data historis performa tetap disimpan.';

        return redirect()
            ->route('websites.show', ['website' => $website, 'step' => 'gsc'])
            ->with('status', $msg);
    }
}
