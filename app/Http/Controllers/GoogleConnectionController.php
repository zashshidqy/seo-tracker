<?php

namespace App\Http\Controllers;

use App\Http\Requests\Google\SelectGscPropertyRequest;
use App\Models\GscConnection;
use App\Services\Google\OAuth\GoogleOAuthService;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\Google\SearchConsole\GscApiException;
use App\Services\Google\SearchConsole\GscSitesClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class GoogleConnectionController extends Controller
{
    private const OAUTH_STATE_KEY = 'google_oauth_state';

    private const OAUTH_STATE_EXPIRES_KEY = 'google_oauth_state_expires_at';

    private const OAUTH_STATE_USER_KEY = 'google_oauth_state_user_id';

    public function __construct(
        private readonly GoogleOAuthService $oauthService,
        private readonly GscConnectionService $connectionService,
        private readonly GscSitesClient $sitesClient,
    ) {}

    public function show(Request $request): View
    {
        Gate::authorize('connect', GscConnection::class);

        $connection = $this->connectionService->activeConnection();
        $properties = [];
        $propertiesError = null;

        if ($connection !== null) {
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

    public function connect(Request $request): RedirectResponse
    {
        Gate::authorize('connect', GscConnection::class);

        if (! $this->oauthService->isConfigured()) {
            return redirect()
                ->route('google.connection.show')
                ->with('error', 'Konfigurasi GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, dan GOOGLE_REDIRECT_URI belum diisi di file .env.');
        }

        $currentOrigin = $request->getSchemeAndHttpHost();
        if (! $this->oauthService->isSameOriginAsRedirect($currentOrigin)) {
            $redirectOrigin = $this->oauthService->redirectOrigin() ?? $this->oauthService->redirectUri();

            return redirect()
                ->route('google.connection.show')
                ->with(
                    'error',
                    "Host aplikasi saat ini ({$currentOrigin}) tidak sama dengan origin GOOGLE_REDIRECT_URI ({$redirectOrigin}). "
                    ."Cookie sesi tidak akan terbawa saat Google callback. Buka aplikasi melalui {$redirectOrigin}/google/connection lalu ulangi koneksi."
                );
        }

        $state = $this->oauthService->generateState();
        $request->session()->put(self::OAUTH_STATE_KEY, $state);
        $request->session()->put(self::OAUTH_STATE_EXPIRES_KEY, now()->addMinutes(10)->timestamp);
        $request->session()->put(self::OAUTH_STATE_USER_KEY, (int) $request->user()->id);
        $request->session()->save();

        return redirect()
            ->away($this->oauthService->buildAuthorizationUrl($state))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function callback(Request $request): RedirectResponse
    {
        Gate::authorize('connect', GscConnection::class);

        $expectedState = $request->session()->pull(self::OAUTH_STATE_KEY);
        $expiresAt = (int) $request->session()->pull(self::OAUTH_STATE_EXPIRES_KEY, 0);
        $stateUserId = $request->session()->pull(self::OAUTH_STATE_USER_KEY);
        $request->session()->save();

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
            return redirect()
                ->route('google.connection.show')
                ->with('error', 'Validasi OAuth state gagal atau sesi kadaluarsa. Silakan ulangi proses koneksi Google.');
        }

        if ($request->filled('error')) {
            return redirect()
                ->route('google.connection.show')
                ->with('error', 'Otorisasi Google dibatalkan atau ditolak oleh pengguna.');
        }

        $code = trim((string) $request->query('code', ''));
        if ($code === '') {
            return redirect()
                ->route('google.connection.show')
                ->with('error', 'Authorization code dari Google OAuth tidak ditemukan.');
        }

        try {
            $tokenPayload = $this->oauthService->exchangeCodeForToken($code);
            $this->connectionService->storeNewConnection($request->user(), $tokenPayload, $request->ip());
        } catch (GscApiException $exception) {
            return redirect()
                ->route('google.connection.show')
                ->with('error', $exception->getMessage());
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
