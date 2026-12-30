<?php

namespace App\Http\Controllers;

use App\Http\Requests\Google\SelectGscPropertyRequest;
use App\Models\Company;
use App\Models\GscConnection;
use App\Models\Website;
use App\Services\Google\OAuth\GoogleOAuthService;
use App\Services\Google\OAuth\GoogleServiceAccountService;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\Google\SearchConsole\GscApiException;
use App\Services\Google\SearchConsole\GscSitesClient;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class GoogleConnectionController extends Controller
{
    private const OAUTH_STATE_KEY = 'google_oauth_state';

    private const OAUTH_STATE_EXPIRES_KEY = 'google_oauth_state_expires_at';

    private const OAUTH_STATE_USER_KEY = 'google_oauth_state_user_id';

    private const OAUTH_STATE_WEBSITE_KEY = 'google_oauth_state_website_id';

    private const OAUTH_STATE_COMPANY_KEY = 'google_oauth_state_company_id';

    public function __construct(
        private readonly GoogleOAuthService $oauthService,
        private readonly GoogleServiceAccountService $serviceAccountService,
        private readonly GscConnectionService $connectionService,
        private readonly GscSitesClient $sitesClient,
        private readonly WebsiteAccessService $websiteAccessService,
    ) {}

    public function show(Request $request): View
    {
        Gate::authorize('connect', GscConnection::class);

        $connection = $this->connectionService->activeConnection();
        $properties = [];
        $propertiesError = null;

        if ($connection !== null && ! $connection->isCsvImport()) {
            try {
                $properties = $this->sitesClient->listProperties($connection);
            } catch (GscApiException $exception) {
                $propertiesError = $exception->getMessage();
            }
        }

        $oauthConfigured = $this->oauthService->isConfigured();
        $currentOrigin = $request->getSchemeAndHttpHost();
        $redirectOrigin = $this->oauthService->redirectOrigin();
        $originMismatch = $oauthConfigured && ! $this->oauthService->isSameOriginAsRedirect($currentOrigin);
        $canonicalConnectionUrl = $redirectOrigin !== null
            ? $redirectOrigin.route('google.connection.show', [], false)
            : route('google.connection.show');

        return view('google.connection', [
            'serviceAccount' => $this->serviceAccountService->statusSummary(),
            'serviceAccountTestResult' => $request->session()->get('service_account_test_result'),
            'oauthConfigured' => $oauthConfigured,
            'redirectUri' => $this->oauthService->redirectUri(),
            'currentOrigin' => $currentOrigin,
            'redirectOrigin' => $redirectOrigin,
            'originMismatch' => $originMismatch,
            'canonicalConnectionUrl' => $canonicalConnectionUrl,
            'scope' => GoogleOAuthService::READONLY_SCOPE,
            'connection' => $connection,
            'properties' => $properties,
            'propertiesError' => $propertiesError,
        ]);
    }

    public function updateServiceAccount(Request $request): RedirectResponse
    {
        Gate::authorize('connect', GscConnection::class);

        $validated = $request->validate([
            'auth_mode' => ['required', Rule::in(['service_account', 'oauth'])],
            'service_account_json' => ['nullable', 'string', 'max:20000'],
            'service_account_file' => ['nullable', 'file', 'max:64'],
        ]);

        $this->serviceAccountService->setAuthMode((string) $validated['auth_mode'], $request->user(), $request->ip());

        $rawJson = '';
        if ($request->hasFile('service_account_file')) {
            $rawJson = trim((string) file_get_contents($request->file('service_account_file')->getRealPath()));
        } elseif (filled($validated['service_account_json'] ?? null)) {
            $rawJson = trim((string) $validated['service_account_json']);
        }

        if ($rawJson !== '') {
            $saved = $this->serviceAccountService->saveEncryptedCredentials($rawJson, $request->user(), $request->ip());
            if (! $saved['ok']) {
                return redirect()
                    ->route('google.connection.show')
                    ->with('error', $saved['message']);
            }

            return redirect()
                ->route('google.connection.show')
                ->with('status', $saved['message']);
        }

        return redirect()
            ->route('google.connection.show')
            ->with('status', 'Mode koneksi Google Search Console berhasil diperbarui ke: '.strtoupper((string) $validated['auth_mode']).'.');
    }

    public function testServiceAccount(Request $request): RedirectResponse
    {
        Gate::authorize('connect', GscConnection::class);

        $result = $this->serviceAccountService->testConnection();

        return redirect()
            ->route('google.connection.show')
            ->with('service_account_test_result', [
                'ok' => $result['ok'],
                'api_enabled' => $result['api_enabled'],
                'properties_count' => count($result['properties']),
                'properties' => $result['properties'],
                'message' => $result['message'],
            ])
            ->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function clearServiceAccount(Request $request): RedirectResponse
    {
        Gate::authorize('connect', GscConnection::class);

        $this->serviceAccountService->clearEncryptedCredentials($request->user(), $request->ip());

        return redirect()
            ->route('google.connection.show')
            ->with('status', 'Kredensial Service Account tersimpan berhasil dihapus dari server.');
    }

    public function connect(Request $request): RedirectResponse
    {
        Gate::authorize('connect', GscConnection::class);

        $website = null;
        if ($request->filled('website_id')) {
            $website = Website::query()->find((int) $request->query('website_id'));
            abort_if($website === null || ! $this->websiteAccessService->canManage($request->user(), $website), 403);
        }

        $fallbackUrl = $website !== null
            ? route('websites.google.wizard', ['website' => $website, 'step' => 1])
            : route('google.connection.show');

        if (! $this->oauthService->isConfigured()) {
            $message = $request->user()->isMasterAdmin()
                ? 'Konfigurasi Google OAuth belum lengkap. Atur Client ID, Client Secret, dan Redirect URI di Master Admin → Google Integration atau .env.'
                : 'Integrasi Google Search Console sedang belum tersedia saat ini. Silakan hubungi pengelola platform.';

            return redirect($fallbackUrl)->with('error', $message);
        }

        $currentOrigin = $request->getSchemeAndHttpHost();
        if (! $this->oauthService->isSameOriginAsRedirect($currentOrigin)) {
            $redirectOrigin = $this->oauthService->redirectOrigin() ?? $this->oauthService->redirectUri();
            $message = $request->user()->isMasterAdmin()
                ? "Host aplikasi saat ini ({$currentOrigin}) tidak sama dengan origin GOOGLE_REDIRECT_URI ({$redirectOrigin}). Cookie sesi tidak akan terbawa saat Google callback. Buka aplikasi melalui {$redirectOrigin}/google/connection lalu ulangi koneksi."
                : 'Koneksi Google hanya dapat dimulai dari alamat domain resmi aplikasi. Silakan akses melalui alamat utama aplikasi lalu coba lagi.';

            return redirect($fallbackUrl)->with('error', $message);
        }

        $state = $this->oauthService->generateState();
        $request->session()->put(self::OAUTH_STATE_KEY, $state);
        $request->session()->put(self::OAUTH_STATE_EXPIRES_KEY, now()->addMinutes(10)->timestamp);
        $request->session()->put(self::OAUTH_STATE_USER_KEY, (int) $request->user()->id);

        if ($website !== null) {
            $request->session()->put(self::OAUTH_STATE_WEBSITE_KEY, (int) $website->id);
            $request->session()->put(self::OAUTH_STATE_COMPANY_KEY, $website->company_id ? (int) $website->company_id : null);
        } else {
            $request->session()->forget([self::OAUTH_STATE_WEBSITE_KEY, self::OAUTH_STATE_COMPANY_KEY]);
        }
        $request->session()->save();

        // Request refresh token cleanly on first workspace connect or explicit reconnect, without forcing unnecessary consent on every call
        $companyId = $website?->company_id ?? $request->user()->active_company_id;
        $hasExistingAccount = $companyId !== null && GscConnection::query()
            ->where('company_id', $companyId)
            ->whereNull('disconnected_at')
            ->where('auth_mode', 'oauth')
            ->exists();
        $forceConsent = $request->boolean('force_consent', ! $hasExistingAccount || $request->boolean('reconnect'));
        $includeIdentity = $website !== null || $request->boolean('include_identity', false);

        return redirect()
            ->away($this->oauthService->buildAuthorizationUrl(
                state: $state,
                includeIdentity: $includeIdentity,
                forceConsent: $forceConsent,
                selectAccount: true,
            ))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function callback(Request $request): RedirectResponse
    {
        Gate::authorize('connect', GscConnection::class);

        $expectedState = $request->session()->pull(self::OAUTH_STATE_KEY);
        $expiresAt = (int) $request->session()->pull(self::OAUTH_STATE_EXPIRES_KEY, 0);
        $stateUserId = $request->session()->pull(self::OAUTH_STATE_USER_KEY);
        $stateWebsiteId = $request->session()->pull(self::OAUTH_STATE_WEBSITE_KEY);
        $stateCompanyId = $request->session()->pull(self::OAUTH_STATE_COMPANY_KEY);
        $request->session()->save();

        $website = $stateWebsiteId ? Website::query()->find((int) $stateWebsiteId) : null;
        if ($website !== null && ! $this->websiteAccessService->canManage($request->user(), $website)) {
            abort(403);
        }

        $fallbackUrl = $website !== null
            ? route('websites.google.wizard', ['website' => $website, 'step' => 1])
            : route('google.connection.show');

        $returnedState = $request->query('state');
        $userMatches = $stateUserId === null || (int) $stateUserId === (int) $request->user()->id;

        if (
            ! is_string($expectedState)
            || ! is_string($returnedState)
            || $expectedState === ''
            || $expiresAt < now()->timestamp
            || ! $userMatches
            || ! hash_equals($expectedState, $returnedState)
        ) {
            return redirect($fallbackUrl)
                ->with('error', 'Validasi OAuth state gagal atau sesi kadaluarsa. Silakan ulangi proses koneksi Google.');
        }

        if ($request->filled('error')) {
            return redirect($fallbackUrl)
                ->with('error', 'Otorisasi Google dibatalkan atau ditolak oleh pengguna.');
        }

        $code = trim((string) $request->query('code', ''));
        if ($code === '') {
            return redirect($fallbackUrl)
                ->with('error', 'Authorization code dari Google OAuth tidak ditemukan.');
        }

        try {
            $tokenPayload = $this->oauthService->exchangeCodeForToken($code);
            $company = $website?->company ?? ($stateCompanyId ? Company::query()->find((int) $stateCompanyId) : null);

            $connection = $this->connectionService->storeNewConnection(
                actor: $request->user(),
                tokenPayload: $tokenPayload,
                ipAddress: $request->ip(),
                company: $company,
                keepOtherWorkspaceAccounts: $website !== null,
            );
        } catch (GscApiException $exception) {
            return redirect($fallbackUrl)
                ->with('error', $exception->getMessage());
        }

        if ($website !== null) {
            return redirect()
                ->route('websites.google.wizard', [
                    'website' => $website,
                    'step' => 2,
                    'connection_id' => $connection->id,
                ])
                ->with('status', 'Akun Google berhasil terhubung. Pilih properti website Anda di bawah ini.');
        }

        return redirect()
            ->route('google.connection.show')
            ->with('status', 'Akun Google berhasil terhubung (read-only). Silakan pilih properti Search Console aktif di bawah ini.');
    }

    public function selectProperty(SelectGscPropertyRequest $request): RedirectResponse
    {
        $connection = $this->connectionService->activeConnection();

        if ($connection === null) {
            return redirect()
                ->route('google.connection.show')
                ->with('error', 'Belum ada koneksi Google aktif. Hubungkan akun Google terlebih dahulu.');
        }

        Gate::authorize('selectProperty', $connection);

        try {
            $updated = $this->connectionService->selectProperty(
                connection: $connection,
                siteUrl: (string) $request->validated('property_url'),
                actor: $request->user(),
                ipAddress: $request->ip()
            );
        } catch (GscApiException $exception) {
            return redirect()
                ->route('google.connection.show')
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('google.connection.show')
            ->with('status', "Properti GSC aktif berhasil disimpan: {$updated->property_url}");
    }

    public function test(Request $request): RedirectResponse
    {
        $connection = $this->connectionService->activeConnection();

        if ($connection === null || blank($connection->property_url)) {
            return redirect()
                ->route('google.connection.show')
                ->with('error', 'Pilih properti GSC aktif terlebih dahulu sebelum menguji koneksi.');
        }

        Gate::authorize('test', $connection);

        $result = $this->sitesClient->testPropertyAccess($connection, (string) $connection->property_url);

        return redirect()
            ->route('google.connection.show')
            ->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $connection = $this->connectionService->activeConnection();

        if ($connection === null) {
            return redirect()
                ->route('google.connection.show')
                ->with('error', 'Tidak ada koneksi Google yang sedang aktif.');
        }

        Gate::authorize('disconnect', $connection);

        $revoked = $this->connectionService->disconnect(
            connection: $connection,
            actor: $request->user(),
            revokeAtGoogle: $request->boolean('revoke_google', true),
            ipAddress: $request->ip()
        );

        return redirect()
            ->route('google.connection.show')
            ->with('status', $revoked
                ? 'Koneksi Google diputus, token lokal dihapus, dan izin berhasil dicabut di Google.'
                : 'Koneksi Google diputus dan seluruh token lokal telah dihapus.');
    }
}
