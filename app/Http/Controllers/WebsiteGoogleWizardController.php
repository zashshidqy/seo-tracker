<?php

namespace App\Http\Controllers;

use App\Models\GscConnection;
use App\Models\Website;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\Google\SearchConsole\GscSitesClient;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WebsiteGoogleWizardController extends Controller
{
    public function __construct(
        private readonly WebsiteAccessService $accessService,
        private readonly GscConnectionService $connectionService,
        private readonly GscSitesClient $sitesClient,
    ) {}

    /**
     * Redirect legacy separate Google Wizard URL seamlessly into Step 3 of the Unified Website Setup Wizard.
     */
    public function show(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);
        Gate::authorize('connect', GscConnection::class);

        $params = ['website' => $website, 'step' => 3];
        if ($request->filled('connection_id')) {
            $params['connection_id'] = (int) $request->query('connection_id');
        }

        return redirect()->route('websites.show', $params);
    }

    /**
     * Verify selected Search Console property via live API test, save mapping, and stay inside Step 3 of Unified Wizard.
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

        $redirectParams = [
            'website' => $website,
            'step' => 3,
            'connection_id' => $connection->id,
        ];

        if (! $result['ok']) {
            return redirect()
                ->route('websites.show', $redirectParams)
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
            ->route('websites.show', $redirectParams)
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
        $targetStep = $request->input('return_to') === 'overview' ? ['website' => $website, 'view' => 'overview'] : ['website' => $website, 'step' => 3];

        if ($connection === null || blank($website->gsc_property_url)) {
            return redirect()
                ->route('websites.show', $targetStep)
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
            ->route('websites.show', $targetStep)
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

        $returnTo = (string) $request->input('return_to', '');
        $targetRoute = $returnTo === 'overview'
            ? ['website' => $website, 'view' => 'overview']
            : ['website' => $website, 'step' => 3];

        $redirectToTarget = static fn (): RedirectResponse => match ($returnTo) {
            'dashboard' => redirect()->route('dashboard'),
            'seo_analysis' => redirect()->route('seo-analysis.index'),
            default => redirect()->route('websites.show', $targetRoute),
        };

        if ($connection === null || blank($website->gsc_property_url)) {
            return $redirectToTarget()
                ->with('error', 'Hubungkan Google Search Console terlebih dahulu sebelum menjalankan sinkronisasi.');
        }

        $syncRun = $this->connectionService->triggerWebsiteSync(
            website: $website,
            actor: $request->user(),
            ipAddress: $request->ip(),
            runSync: false,
        );

        if ($syncRun === null) {
            return $redirectToTarget()
                ->with('error', 'Tidak dapat memulai sinkronisasi Search Console. Periksa status koneksi Google Anda.');
        }

        return $redirectToTarget()
            ->with('status', 'Sinkronisasi Google Search Console dijadwalkan (Queued). Data Search Console Google biasanya memiliki jeda 1–2 hari.');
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
            ->route('websites.show', ['website' => $website, 'step' => 3])
            ->with('status', $msg);
    }
}
