<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\GscConnectionStatus;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Enums\WebsitePlatform;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\User;
use App\Models\Website;
use App\Services\Google\OAuth\GoogleIntegrationConfigService;
use App\Services\Google\OAuth\GoogleOAuthService;
use App\Services\Google\SearchConsole\GscPropertyMatcher;
use App\Services\Google\SearchConsole\GscSitesClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class OneClickGoogleOAuthConnectionTest extends TestCase
{
    use RefreshDatabase;

    private function createCompanyWithAdmin(string $name, string $domain): array
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.strtolower(Str::random(4)),
            'status' => 'active',
        ]);

        $companyAdmin = User::factory()->create([
            'role' => UserRole::SeoStaff,
            'active_company_id' => $company->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        CompanyMembership::query()->create([
            'company_id' => $company->id,
            'user_id' => $companyAdmin->id,
            'role' => CompanyRole::CompanyAdmin,
            'is_active' => true,
        ]);

        $website = Website::query()->create([
            'company_id' => $company->id,
            'name' => $name.' Site',
            'domain' => $domain,
            'base_url' => 'https://'.$domain,
            'platform' => WebsitePlatform::WordPress,
            'gsc_property_type' => 'url_prefix',
            'gsc_connection_status' => 'not_connected',
            'created_by' => $companyAdmin->id,
        ]);

        $website->users()->syncWithoutDetaching([$companyAdmin->id => ['access_role' => 'owner']]);

        return [$company, $companyAdmin, $website];
    }

    private function configurePlatformOAuth(): void
    {
        config([
            'services.google.client_id' => 'platform-client-123456.apps.googleusercontent.com',
            'services.google.client_secret' => 'platform-secret-never-exposed',
            'services.google.redirect' => 'http://127.0.0.1:8000/google/callback',
            'services.google.scopes' => [GoogleOAuthService::READONLY_SCOPE],
        ]);
    }

    public function test_master_admin_can_configure_platform_google_oauth_and_secret_is_never_exposed(): void
    {
        config([
            'services.google.client_id' => '',
            'services.google.client_secret' => '',
            'services.google.redirect' => '',
        ]);

        $master = User::factory()->create([
            'role' => UserRole::Admin,
            'is_master_admin' => true,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($master)
            ->get(route('master-admin.google-integration.index'))
            ->assertOk()
            ->assertSee('Not Configured');

        $this->actingAs($master)
            ->put(route('master-admin.google-integration.update'), [
                'client_id' => '999999-testclient.apps.googleusercontent.com',
                'client_secret' => 'super-secret-oauth-value-xyz',
                'redirect_uri' => 'https://seo.securesystem.id/google/callback',
            ])
            ->assertRedirect(route('master-admin.google-integration.index'));

        $rawDbSecret = (string) DB::table('application_settings')
            ->where('key', GoogleIntegrationConfigService::KEY_CLIENT_SECRET_ENC)
            ->value('value');
        $this->assertNotSame('', $rawDbSecret);
        $this->assertStringNotContainsString('super-secret-oauth-value-xyz', $rawDbSecret);

        $this->actingAs($master)
            ->get(route('master-admin.google-integration.index'))
            ->assertOk()
            ->assertSee('Ready')
            ->assertDontSee('super-secret-oauth-value-xyz');

        // Regular company admin cannot access Master Admin Google Integration config
        [, $companyAdmin] = $this->createCompanyWithAdmin('Tenant One', 'tenantone.example.com');
        $this->actingAs($companyAdmin)
            ->get(route('master-admin.google-integration.index'))
            ->assertForbidden();
    }

    public function test_company_admin_one_click_oauth_flow_discovers_matches_verifies_and_syncs(): void
    {
        Queue::fake();
        $this->configurePlatformOAuth();
        [$company, $companyAdmin, $website] = $this->createCompanyWithAdmin('Asatech', 'asatechid.com');

        // Website details shows simple Connect Google button (no Service Account JSON / Client ID form)
        $this->actingAs($companyAdmin)
            ->get(route('websites.show', ['website' => $website, 'step' => 'gsc']))
            ->assertOk()
            ->assertSee('Connect Google')
            ->assertDontSee('Service Account');

        // Step 1: Click Connect Google
        $connectRes = $this->actingAs($companyAdmin)
            ->get(route('google.connect', ['website_id' => $website->id, 'include_identity' => 1]));
        $connectRes->assertRedirect();

        $authUrl = (string) $connectRes->headers->get('Location');
        $this->assertStringContainsString('webmasters.readonly', $authUrl);
        $this->assertStringContainsString('openid', $authUrl);
        $this->assertStringContainsString('email', $authUrl);
        $this->assertStringContainsString('access_type=offline', $authUrl);
        $this->assertStringNotContainsString('gmail', strtolower($authUrl));
        $this->assertStringNotContainsString('drive', strtolower($authUrl));

        $state = (string) session('google_oauth_state');

        // Mock Google Token + UserInfo + Sites Discovery + Live Search Analytics Test
        Http::fake([
            GoogleOAuthService::TOKEN_ENDPOINT => Http::response([
                'access_token' => 'live-access-token-abc',
                'refresh_token' => 'live-refresh-token-xyz',
                'expires_in' => 3600,
                'scope' => GoogleOAuthService::READONLY_SCOPE.' openid email',
                'token_type' => 'Bearer',
            ], 200),
            GoogleOAuthService::USERINFO_ENDPOINT => Http::response([
                'sub' => 'google-sub-001',
                'email' => 'seo@asatechid.com',
                'name' => 'SEO Asatech',
            ], 200),
            GscSitesClient::SITES_ENDPOINT => Http::response([
                'siteEntry' => [
                    ['siteUrl' => 'sc-domain:asatechid.com', 'permissionLevel' => 'siteOwner'],
                    ['siteUrl' => 'https://asatechid.com/', 'permissionLevel' => 'siteFullUser'],
                    ['siteUrl' => 'https://unrelated.example.org/', 'permissionLevel' => 'siteOwner'],
                ],
            ], 200),
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response([
                'rows' => [['keys' => ['https://asatechid.com/'], 'clicks' => 12, 'impressions' => 300, 'ctr' => 0.04, 'position' => 4.2]],
            ], 200),
        ]);

        // OAuth Callback stores encrypted workspace connection & redirects to Step 2
        $callback = $this->actingAs($companyAdmin)->get(route('google.callback', [
            'state' => $state,
            'code' => 'auth-code-ok',
        ]));

        $connection = GscConnection::query()->where('company_id', $company->id)->firstOrFail();
        $this->assertSame('seo@asatechid.com', $connection->google_email);
        $callback->assertRedirect(route('websites.google.wizard', [
            'website' => $website,
            'step' => 2,
            'connection_id' => $connection->id,
        ]));

        // Step 2: Property Discovery page shows matched properties & recommended badge, never leaks tokens
        $step2 = $this->actingAs($companyAdmin)->get(route('websites.google.wizard', [
            'website' => $website,
            'step' => 2,
            'connection_id' => $connection->id,
        ]));
        $step2->assertOk()
            ->assertSee('Pilih Website Property')
            ->assertSee('https://asatechid.com/')
            ->assertSee('sc-domain:asatechid.com')
            ->assertSee('Direkomendasikan')
            ->assertSee('seo@asatechid.com')
            ->assertDontSee('live-access-token-abc')
            ->assertDontSee('live-refresh-token-xyz');

        // Step 2 -> Step 3 -> Step 4: Select property -> runs live test -> saves -> queues initial sync
        $connectProp = $this->actingAs($companyAdmin)->post(route('websites.google.connect-property', $website), [
            'connection_id' => $connection->id,
            'property_url' => 'sc-domain:asatechid.com',
        ]);
        $connectProp->assertRedirect(route('websites.google.wizard', [
            'website' => $website,
            'step' => 4,
            'connection_id' => $connection->id,
        ]));

        $website->refresh();
        $this->assertTrue($website->isGscConnected());
        $this->assertSame('sc-domain:asatechid.com', $website->gsc_property_url);
        $this->assertSame('siteOwner', $website->gsc_permission_level);
        $this->assertSame($connection->id, $website->gsc_connection_id);
        $this->assertGreaterThanOrEqual(2, GscSyncRun::query()->where('website_id', $website->id)->count());

        // Step 4 Complete page renders verified Connected summary & Continue to Dashboard
        $this->actingAs($companyAdmin)
            ->get(route('websites.google.wizard', ['website' => $website, 'step' => 4, 'connection_id' => $connection->id]))
            ->assertOk()
            ->assertSee('Google Search Console Terhubung!')
            ->assertSee('Continue to Dashboard');

        // Website Details now shows Connected + Account + Property + Manage Connection + Sync Now
        $this->actingAs($companyAdmin)
            ->get(route('websites.show', ['website' => $website, 'step' => 'gsc']))
            ->assertOk()
            ->assertSee('Connected')
            ->assertSee('seo@asatechid.com')
            ->assertSee('sc-domain:asatechid.com')
            ->assertSee('Manage Connection')
            ->assertSee('Sync Now');
    }

    public function test_property_not_found_and_matcher_rules_handle_domains_subdomains_and_lookalikes(): void
    {
        $this->configurePlatformOAuth();
        [$company, $companyAdmin, $website] = $this->createCompanyWithAdmin('Shop Web', 'blog.example.com');

        $matcher = app(GscPropertyMatcher::class);
        $result = $matcher->matchForWebsite($website, [
            ['siteUrl' => 'https://notexample.com/', 'permissionLevel' => 'siteOwner'],
            ['siteUrl' => 'https://shop.example.com/', 'permissionLevel' => 'siteOwner'],
            ['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteFullUser'],
            ['siteUrl' => 'https://blog.example.com/', 'permissionLevel' => 'siteRestrictedUser'],
        ]);

        // Exact blog.example.com ranked #1, parent sc-domain:example.com #2, lookalike & shop.example.com excluded!
        $this->assertCount(2, $result['matching']);
        $this->assertSame('https://blog.example.com/', $result['matching'][0]['siteUrl']);
        $this->assertTrue($result['matching'][0]['recommended']);
        $this->assertSame('Restricted User', $result['matching'][0]['permission_label']);
        $this->assertSame('sc-domain:example.com', $result['matching'][1]['siteUrl']);
        $this->assertCount(2, $result['other']);

        // When account has 0 properties, Step 2 shows friendly empty state & 4 recovery actions
        $connection = GscConnection::factory()->create([
            'company_id' => $company->id,
            'user_id' => $companyAdmin->id,
            'google_email' => 'empty@example.com',
            'auth_mode' => 'oauth',
            'encrypted_token' => ['access_token' => 'ok', 'refresh_token' => 'ref'],
            'token_expires_at' => now()->addHour(),
        ]);

        Http::fake([
            GscSitesClient::SITES_ENDPOINT => Http::response(['siteEntry' => []], 200),
        ]);

        $this->actingAs($companyAdmin)
            ->get(route('websites.google.wizard', ['website' => $website, 'step' => 2, 'connection_id' => $connection->id]))
            ->assertOk()
            ->assertSee('Website belum ditemukan di akun Google ini.')
            ->assertSee('Try Another Google Account')
            ->assertSee('Retry')
            ->assertSee('View Help')
            ->assertSee('Back to Website');
    }

    public function test_oauth_cancel_revoked_token_quota_429_and_wrong_property_are_handled_honestly(): void
    {
        $this->configurePlatformOAuth();
        [$company, $companyAdmin, $website] = $this->createCompanyWithAdmin('Error Cases', 'errors.example.com');

        // 1. User cancels OAuth consent
        $this->actingAs($companyAdmin)->get(route('google.connect', ['website_id' => $website->id]));
        $state = (string) session('google_oauth_state');

        $this->actingAs($companyAdmin)
            ->get(route('google.callback', ['state' => $state, 'error' => 'access_denied']))
            ->assertRedirect(route('websites.google.wizard', ['website' => $website, 'step' => 1]))
            ->assertSessionHas('error');
        $this->assertDatabaseCount('gsc_connections', 0);

        // 2. Expired token whose refresh fails with invalid_grant -> marked AccessRevoked, NEVER Connected
        $connection = GscConnection::factory()->create([
            'company_id' => $company->id,
            'user_id' => $companyAdmin->id,
            'google_email' => 'revoked@example.com',
            'auth_mode' => 'oauth',
            'encrypted_token' => ['access_token' => 'old', 'refresh_token' => 'revoked-ref'],
            'token_expires_at' => now()->subMinutes(10),
        ]);

        Http::fake([
            GoogleOAuthService::TOKEN_ENDPOINT => Http::response(['error' => 'invalid_grant'], 400),
        ]);

        $this->actingAs($companyAdmin)
            ->post(route('websites.google.connect-property', $website), [
                'connection_id' => $connection->id,
                'property_url' => 'https://errors.example.com/',
            ])
            ->assertRedirect(route('websites.google.wizard', ['website' => $website, 'step' => 3, 'connection_id' => $connection->id]));

        $website->refresh();
        $this->assertFalse($website->isGscConnected());
        $this->assertSame(GscConnectionStatus::AccessRevoked->value, $website->gsc_connection_status);

        // 3. API Quota Exceeded (429) during Search Analytics verification test -> GoogleApiUnavailable
        $freshConn = GscConnection::factory()->create([
            'company_id' => $company->id,
            'user_id' => $companyAdmin->id,
            'google_email' => 'quota@example.com',
            'auth_mode' => 'oauth',
            'encrypted_token' => ['access_token' => 'valid', 'refresh_token' => 'valid-ref'],
            'token_expires_at' => now()->addHour(),
        ]);

        Http::fake([
            GscSitesClient::SITES_ENDPOINT => Http::response([
                'siteEntry' => [['siteUrl' => 'https://errors.example.com/', 'permissionLevel' => 'siteOwner']],
            ], 200),
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response(['error' => ['code' => 429]], 429),
        ]);

        $this->actingAs($companyAdmin)
            ->post(route('websites.google.connect-property', $website), [
                'connection_id' => $freshConn->id,
                'property_url' => 'https://errors.example.com/',
            ])
            ->assertRedirect(route('websites.google.wizard', ['website' => $website, 'step' => 3, 'connection_id' => $freshConn->id]));

        $website->refresh();
        $this->assertFalse($website->isGscConnected());
        $this->assertSame(GscConnectionStatus::GoogleApiUnavailable->value, $website->gsc_connection_status);
    }

    public function test_workspace_multi_website_multi_account_tenant_isolation_and_disconnect_preserve_history(): void
    {
        Queue::fake();
        $this->configurePlatformOAuth();

        [$companyA, $adminA, $websiteA1] = $this->createCompanyWithAdmin('Company Alpha', 'alpha1.example.com');
        $websiteA2 = Website::query()->create([
            'company_id' => $companyA->id,
            'name' => 'Alpha Blog',
            'domain' => 'alpha2.example.com',
            'base_url' => 'https://alpha2.example.com',
            'platform' => WebsitePlatform::WordPress,
            'created_by' => $adminA->id,
        ]);

        [$companyB, $adminB, $websiteB] = $this->createCompanyWithAdmin('Company Beta', 'beta.example.com');

        // Workspace A has two Google accounts active simultaneously
        $connA1 = GscConnection::factory()->create([
            'company_id' => $companyA->id,
            'user_id' => $adminA->id,
            'google_email' => 'team1@alpha.com',
            'auth_mode' => 'oauth',
            'encrypted_token' => ['access_token' => 'tok-a1', 'refresh_token' => 'ref-a1'],
            'token_expires_at' => now()->addHour(),
        ]);

        $connA2 = GscConnection::factory()->create([
            'company_id' => $companyA->id,
            'user_id' => $adminA->id,
            'google_email' => 'team2@alpha.com',
            'auth_mode' => 'oauth',
            'encrypted_token' => ['access_token' => 'tok-a2', 'refresh_token' => 'ref-a2'],
            'token_expires_at' => now()->addHour(),
        ]);

        // Step 1 on website A2 lists existing workspace A accounts so user does not need repeated OAuth
        $this->actingAs($adminA)
            ->get(route('websites.google.wizard', ['website' => $websiteA2, 'step' => 1]))
            ->assertOk()
            ->assertSee('team1@alpha.com')
            ->assertSee('team2@alpha.com')
            ->assertSee('Gunakan Akun Ini');

        // Tenant B attempting to link Tenant B website to Tenant A connection is strictly blocked (403)
        $this->actingAs($adminB)
            ->post(route('websites.google.connect-property', $websiteB), [
                'connection_id' => $connA1->id,
                'property_url' => 'https://alpha1.example.com/',
            ])
            ->assertForbidden();

        // SEO Staff in Company A cannot connect or disconnect, but can view website & sync
        $staffA = User::factory()->create([
            'role' => UserRole::SeoStaff,
            'active_company_id' => $companyA->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        CompanyMembership::query()->create([
            'company_id' => $companyA->id,
            'user_id' => $staffA->id,
            'role' => CompanyRole::SeoStaff,
            'is_active' => true,
        ]);

        $this->actingAs($staffA)
            ->get(route('websites.google.wizard', $websiteA1))
            ->assertForbidden();

        // Connect Website A1, seed historical GSC row, then Disconnect -> historical row MUST be preserved!
        Http::fake([
            GscSitesClient::SITES_ENDPOINT => Http::response([
                'siteEntry' => [['siteUrl' => 'https://alpha1.example.com/', 'permissionLevel' => 'siteOwner']],
            ], 200),
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response(['rows' => []], 200),
            GoogleOAuthService::REVOKE_ENDPOINT => Http::response([], 200),
        ]);

        $this->actingAs($adminA)
            ->post(route('websites.google.connect-property', $websiteA1), [
                'connection_id' => $connA1->id,
                'property_url' => 'https://alpha1.example.com/',
            ])
            ->assertRedirect();

        $syncRun = GscSyncRun::query()->create([
            'website_id' => $websiteA1->id,
            'connection_id' => $connA1->id,
            'property_url' => 'https://alpha1.example.com/',
            'report_type' => GscReportType::Web,
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->subDays(2)->toDateString(),
            'dimension_schema' => ['query'],
            'status' => SyncStatus::Completed,
            'rows_received' => 1,
        ]);

        GscPerformanceRow::query()->create([
            'connection_id' => $connA1->id,
            'sync_run_id' => $syncRun->id,
            'property_url' => 'https://alpha1.example.com/',
            'property_hash' => GscPerformanceRow::hashProperty('https://alpha1.example.com/'),
            'report_type' => 'web',
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->subDays(2)->toDateString(),
            'dimension_schema' => ['query'],
            'dimensions' => ['query' => 'seo tracker'],
            'dimensions_hash' => GscPerformanceRow::hashDimensions(['query'], ['query' => 'seo tracker']),
            'clicks' => 25,
            'impressions' => 400,
            'ctr' => 0.0625,
            'position' => 3.5,
        ]);

        // SEO Staff CAN trigger manual sync on connected website
        $this->actingAs($staffA)
            ->post(route('websites.google.sync', $websiteA1))
            ->assertRedirect(route('websites.show', ['website' => $websiteA1, 'step' => 'gsc']))
            ->assertSessionHas('status');

        // Company Admin disconnects Google -> token wiped, website unlinked, historical GSC rows intact!
        $this->actingAs($adminA)
            ->post(route('websites.google.disconnect', $websiteA1), ['disconnect_account' => 1])
            ->assertRedirect(route('websites.show', ['website' => $websiteA1, 'step' => 'gsc']));

        $websiteA1->refresh();
        $connA1->refresh();
        $this->assertFalse($websiteA1->isGscConnected());
        $this->assertNull($websiteA1->gsc_connection_id);
        $this->assertNotNull($connA1->disconnected_at);
        $this->assertSame([], $connA1->encrypted_token);
        $this->assertDatabaseCount('gsc_performance_rows', 1);

        // Second Google Account in Company A remains completely unaffected!
        $this->assertTrue($connA2->fresh()->isConnected());
    }
}
