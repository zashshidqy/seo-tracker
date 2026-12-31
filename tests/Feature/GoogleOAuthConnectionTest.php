<?php

namespace Tests\Feature;

use App\Models\GscConnection;
use App\Models\User;
use App\Services\Google\OAuth\GoogleOAuthService;
use App\Services\Google\SearchConsole\GscSitesClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleOAuthConnectionTest extends TestCase
{
    use RefreshDatabase;

    private function configureOAuthEnv(): void
    {
        config([
            'services.google.client_id' => 'test-google-client-id.apps.googleusercontent.com',
            'services.google.client_secret' => 'test-google-client-secret',
            'services.google.redirect' => 'http://127.0.0.1:8000/google/callback',
            'services.google.scopes' => [GoogleOAuthService::READONLY_SCOPE],
        ]);
    }

    public function test_non_admin_roles_are_forbidden_from_managing_google_oauth_connection(): void
    {
        $staff = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();

        foreach ([$staff, $management] as $user) {
            $this->actingAs($user)->get(route('google.connection.show'))->assertForbidden();
            $this->actingAs($user)->get(route('google.connect'))->assertForbidden();
            $this->actingAs($user)->get(route('google.callback'))->assertForbidden();
            $this->actingAs($user)->post(route('google.properties.select'), ['property_url' => 'sc-domain:demo.example.test'])->assertForbidden();
            $this->actingAs($user)->post(route('google.test'))->assertForbidden();
            $this->actingAs($user)->post(route('google.disconnect'))->assertForbidden();
        }
    }

    public function test_connect_redirects_to_google_with_readonly_scope_and_validates_state_strictly(): void
    {
        $this->configureOAuthEnv();
        $admin = User::factory()->masterAdmin()->create();

        $connectResponse = $this->actingAs($admin)->get(route('google.connect'));
        $connectResponse->assertRedirect();

        $targetUrl = (string) $connectResponse->headers->get('Location');
        $this->assertStringStartsWith(GoogleOAuthService::AUTH_ENDPOINT, $targetUrl);
        $this->assertStringContainsString('webmasters.readonly', $targetUrl);
        $this->assertStringContainsString('access_type=offline', $targetUrl);

        $storedState = (string) session('google_oauth_state');
        $this->assertSame(64, strlen($storedState));

        // TC-017: Mismatched state is rejected cleanly without creating a connection.
        $badStateResponse = $this->actingAs($admin)->get(route('google.callback', [
            'state' => 'forged-csrf-state',
            'code' => 'auth-code-123',
        ]));

        $badStateResponse->assertRedirect(route('google.connection.show'));
        $badStateResponse->assertSessionHas('error');
        $this->assertDatabaseCount('gsc_connections', 0);

        // Replaying the original state after failed attempt also fails (single-use).
        $replayResponse = $this->actingAs($admin)->get(route('google.callback', [
            'state' => $storedState,
            'code' => 'auth-code-123',
        ]));
        $replayResponse->assertSessionHas('error');
        $this->assertDatabaseCount('gsc_connections', 0);
    }

    public function test_valid_oauth_callback_encrypts_tokens_and_never_leaks_them_to_ui_or_logs(): void
    {
        $this->configureOAuthEnv();
        $admin = User::factory()->masterAdmin()->create();

        Http::fake([
            GoogleOAuthService::TOKEN_ENDPOINT => Http::response([
                'access_token' => 'mock-access-token-secret-xyz',
                'refresh_token' => 'mock-refresh-token-secret-xyz',
                'expires_in' => 3600,
                'scope' => GoogleOAuthService::READONLY_SCOPE,
                'token_type' => 'Bearer',
            ], 200),
            GscSitesClient::SITES_ENDPOINT => Http::response([
                'siteEntry' => [
                    ['siteUrl' => 'sc-domain:demo.example.test', 'permissionLevel' => 'siteOwner'],
                    ['siteUrl' => 'https://unverified.example.test/', 'permissionLevel' => 'siteUnverifiedUser'],
                ],
            ], 200),
        ]);

        $this->actingAs($admin)->get(route('google.connect'));
        $state = (string) session('google_oauth_state');

        $callbackResponse = $this->actingAs($admin)->get(route('google.callback', [
            'state' => $state,
            'code' => 'valid-oauth-code',
        ]));

        $callbackResponse->assertRedirect(route('google.connection.show'));
        $callbackResponse->assertSessionHas('status');

        $connection = GscConnection::query()->firstOrFail();
        $rawEncrypted = (string) DB::table('gsc_connections')->where('id', $connection->id)->value('encrypted_token');
        $this->assertStringNotContainsString('mock-access-token-secret-xyz', $rawEncrypted);
        $this->assertStringNotContainsString('mock-refresh-token-secret-xyz', $rawEncrypted);

        // Render connection page: verified property shown, unverified filtered out, tokens NEVER rendered.
        $page = $this->actingAs($admin)->get(route('google.connection.show'));
        $page->assertOk();
        $page->assertSee('sc-domain:demo.example.test');
        $page->assertDontSee('unverified.example.test');
        $page->assertDontSee('mock-access-token-secret-xyz');
        $page->assertDontSee('mock-refresh-token-secret-xyz');

        // Activity log has gsc.connected with zero token values.
        $log = DB::table('activity_logs')->where('action', 'gsc.connected')->first();
        $this->assertNotNull($log);
        $this->assertStringNotContainsString('mock-access-token-secret-xyz', (string) $log->metadata);
    }

    public function test_property_selection_test_connection_token_refresh_and_disconnect_work_cleanly(): void
    {
        $this->configureOAuthEnv();
        $admin = User::factory()->masterAdmin()->create();

        // Expired token to verify automatic server-side refresh before API call.
        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => null,
            'encrypted_token' => [
                'access_token' => 'expired-token',
                'refresh_token' => 'valid-refresh-token',
                'scope' => GoogleOAuthService::READONLY_SCOPE,
            ],
            'token_expires_at' => now()->subMinutes(5),
        ]);

        Http::fake([
            GoogleOAuthService::TOKEN_ENDPOINT => Http::response([
                'access_token' => 'refreshed-access-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            GscSitesClient::SITES_ENDPOINT => Http::response([
                'siteEntry' => [
                    ['siteUrl' => 'sc-domain:demo.example.test', 'permissionLevel' => 'siteFullUser'],
                ],
            ], 200),
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response([
                'rows' => [],
            ], 200),
            GoogleOAuthService::REVOKE_ENDPOINT => Http::response([], 200),
        ]);

        // TC-018: Attempting to select an unauthorized property is rejected.
        $this->actingAs($admin)
            ->post(route('google.properties.select'), ['property_url' => 'https://not-owned.example.test/'])
            ->assertRedirect(route('google.connection.show'))
            ->assertSessionHas('error');
        $this->assertNull($connection->fresh()->property_url);

        // Selecting an authorized property persists exact siteUrl verbatim & preserved refresh_token.
        $this->actingAs($admin)
            ->post(route('google.properties.select'), ['property_url' => 'sc-domain:demo.example.test'])
            ->assertRedirect(route('google.connection.show'))
            ->assertSessionHas('status');

        $connection->refresh();
        $this->assertSame('sc-domain:demo.example.test', $connection->property_url);
        $this->assertSame('refreshed-access-token', $connection->encrypted_token['access_token']);
        $this->assertSame('valid-refresh-token', $connection->encrypted_token['refresh_token']);

        // Test connection sends `type: web` (never deprecated `searchType`).
        $this->actingAs($admin)
            ->post(route('google.test'))
            ->assertRedirect(route('google.connection.show'))
            ->assertSessionHas('status');

        Http::assertSent(function (HttpClientRequest $request): bool {
            if (! str_contains($request->url(), 'searchAnalytics/query')) {
                return false;
            }
            $data = $request->data();

            return ($data['type'] ?? null) === 'web' && ! array_key_exists('searchType', $data);
        });

        // Disconnect revokes token, wipes local encrypted_token, and sets disconnected_at.
        $this->actingAs($admin)
            ->post(route('google.disconnect'), ['revoke_google' => '1'])
            ->assertRedirect(route('google.connection.show'))
            ->assertSessionHas('status');

        $connection->refresh();
        $this->assertFalse($connection->isConnected());
        $this->assertSame([], $connection->encrypted_token);
    }

    public function test_connect_blocks_origin_mismatch_between_request_host_and_redirect_uri(): void
    {
        $this->configureOAuthEnv();
        $admin = User::factory()->masterAdmin()->create();

        // Accessing connection page via Laragon virtual host while redirect URI targets 127.0.0.1:8000
        $showResponse = $this->actingAs($admin)->get('http://seo-monitoring.test/google/connection');
        $showResponse->assertOk();
        $showResponse->assertSee('Host Aplikasi Tidak Sama dengan GOOGLE_REDIRECT_URI');
        $showResponse->assertSee('http://127.0.0.1:8000/google/connection');

        // Direct initiation from mismatched host (seo-monitoring.test or localhost:8000) is blocked cleanly
        foreach (['http://seo-monitoring.test/google/connect', 'http://localhost:8000/google/connect'] as $mismatchedUrl) {
            $response = $this->actingAs($admin)->get($mismatchedUrl);
            $response->assertRedirect();
            $this->assertStringNotContainsString(
                GoogleOAuthService::AUTH_ENDPOINT,
                (string) $response->headers->get('Location')
            );
            $response->assertSessionHas('error');
            $this->assertNull(session('google_oauth_state'));
        }
    }

    public function test_oauth_state_round_trip_persists_in_database_session_and_rejects_expired_or_wrong_user_state(): void
    {
        config([
            'session.driver' => 'database',
            'services.google.client_id' => '  test-google-client-id.apps.googleusercontent.com  ',
            'services.google.client_secret' => '  test-google-client-secret  ',
            'services.google.redirect' => '  http://127.0.0.1:8000/google/callback  ',
            'services.google.scopes' => [GoogleOAuthService::READONLY_SCOPE],
        ]);

        $admin = User::factory()->masterAdmin()->create();
        $otherAdmin = User::factory()->masterAdmin()->create();

        // 1. Expired state is rejected cleanly
        $this->actingAs($admin)
            ->withSession([
                'google_oauth_state' => str_repeat('a', 64),
                'google_oauth_state_expires_at' => now()->subMinute()->timestamp,
                'google_oauth_state_user_id' => $admin->id,
            ])
            ->get('http://127.0.0.1:8000/google/callback?state='.str_repeat('a', 64).'&code=expired-code')
            ->assertRedirect(route('google.connection.show'))
            ->assertSessionHas('error');

        // 2. State bound to a different admin user is rejected cleanly
        $this->actingAs($otherAdmin)
            ->withSession([
                'google_oauth_state' => str_repeat('b', 64),
                'google_oauth_state_expires_at' => now()->addMinutes(5)->timestamp,
                'google_oauth_state_user_id' => $admin->id,
            ])
            ->get('http://127.0.0.1:8000/google/callback?state='.str_repeat('b', 64).'&code=wrong-user-code')
            ->assertRedirect(route('google.connection.show'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('gsc_connections', 0);

        // 3. Full round-trip on matching origin persists state in database session and trims config whitespace
        Http::fake([
            GoogleOAuthService::TOKEN_ENDPOINT => Http::response([
                'access_token' => 'db-session-access-token',
                'refresh_token' => 'db-session-refresh-token',
                'expires_in' => 3600,
                'scope' => GoogleOAuthService::READONLY_SCOPE,
                'token_type' => 'Bearer',
            ], 200),
        ]);

        $connectResponse = $this->actingAs($admin)->get('http://127.0.0.1:8000/google/connect');
        $connectResponse->assertRedirect();
        $this->assertStringContainsString('no-store', (string) $connectResponse->headers->get('Cache-Control'));

        $location = (string) $connectResponse->headers->get('Location');
        $this->assertStringContainsString('client_id=test-google-client-id.apps.googleusercontent.com', $location);
        $this->assertStringContainsString('redirect_uri=http%3A%2F%2F127.0.0.1%3A8000%2Fgoogle%2Fcallback', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $queryParams);
        $stateFromUrl = (string) ($queryParams['state'] ?? '');
        $this->assertSame(64, strlen($stateFromUrl));
        $this->assertDatabaseCount('sessions', 1);

        $callbackResponse = $this->actingAs($admin)->get('http://127.0.0.1:8000/google/callback?'.http_build_query([
            'state' => $stateFromUrl,
            'code' => 'valid-db-session-code',
        ]));

        $callbackResponse->assertRedirect(route('google.connection.show'));
        $callbackResponse->assertSessionHas('status');
        $this->assertDatabaseCount('gsc_connections', 1);
        $this->assertNull(session('google_oauth_state'));

        Http::assertSent(function (HttpClientRequest $request): bool {
            $data = $request->data();

            return $request->url() === GoogleOAuthService::TOKEN_ENDPOINT
                && ($data['client_id'] ?? null) === 'test-google-client-id.apps.googleusercontent.com'
                && ($data['client_secret'] ?? null) === 'test-google-client-secret'
                && ($data['redirect_uri'] ?? null) === 'http://127.0.0.1:8000/google/callback';
        });
    }
}
