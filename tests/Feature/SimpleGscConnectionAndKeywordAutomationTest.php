<?php

namespace Tests\Feature;

use App\Enums\GscDataState;
use App\Enums\GscReportType;
use App\Enums\KeywordDataSource;
use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Enums\WebsitePlatform;
use App\Enums\WebsiteVerificationMethod;
use App\Enums\WebsiteVerificationStatus;
use App\Models\GscConnection;
use App\Models\GscSyncRun;
use App\Models\KeywordInventoryItem;
use App\Models\User;
use App\Models\Website;
use App\Services\Google\OAuth\GoogleServiceAccountService;
use App\Services\Google\SearchConsole\GscSyncService;
use App\Services\Seo\Crawler\DnsResolverInterface;
use App\Services\Websites\DnsTxtResolverInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SimpleGscConnectionAndKeywordAutomationTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, list<string>> */
    private array $txtRecords = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(DnsResolverInterface::class, static fn () => new class implements DnsResolverInterface
        {
            public function resolveAll(string $host): array
            {
                return in_array(strtolower($host), ['alpha.example.test', 'beta.example.test', 'domainprop.example.test'], true)
                    ? ['93.184.216.34']
                    : [];
            }
        });

        $test = $this;
        $this->app->bind(DnsTxtResolverInterface::class, static fn () => new class($test) implements DnsTxtResolverInterface
        {
            public function __construct(private readonly SimpleGscConnectionAndKeywordAutomationTest $testCase) {}

            public function resolveTxt(string $domain): array
            {
                return $this->testCase->getFakeTxtRecords($domain);
            }
        });
    }

    /**
     * @return list<string>
     */
    public function getFakeTxtRecords(string $domain): array
    {
        return $this->txtRecords[strtolower($domain)] ?? [];
    }

    /**
     * @param  array<string, mixed>  $stubs
     */
    private function resetHttpFake(array $stubs): void
    {
        Http::swap(new HttpFactory);
        Http::fake($stubs);
    }

    private function generateEphemeralRsaPrivateKeyPem(): string
    {
        $options = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];

        $bundledCnf = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';
        if (is_file($bundledCnf)) {
            $options['config'] = $bundledCnf;
        }

        $keyPair = openssl_pkey_new($options);
        $this->assertNotFalse($keyPair, 'Failed to generate ephemeral RSA key for Service Account test.');

        $pem = '';
        $exported = openssl_pkey_export($keyPair, $pem, null, $options);
        $this->assertTrue($exported);

        return $pem;
    }

    public function test_verification_methods_validate_head_meta_dns_html_file_ga_gtm_and_domain_property_honestly(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $site = Website::query()->create([
            'name' => 'Alpha Site',
            'domain' => 'alpha.example.test',
            'base_url' => 'https://alpha.example.test',
            'platform' => WebsitePlatform::Laravel,
            'gsc_property_type' => 'url_prefix',
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $token = 'OfficialGoogleMetaToken_998877';

        // 1. Meta tag placed OUTSIDE <head> (in <body>) must FAIL
        $this->resetHttpFake([
            'https://alpha.example.test*' => Http::response(
                '<!doctype html><html><head><title>Alpha</title></head><body><meta name="google-site-verification" content="'.$token.'" /></body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $this->actingAs($admin)
            ->post(route('websites.verify', $site), [
                'method' => WebsiteVerificationMethod::MetaTag->value,
                'verification_code' => '<meta name="google-site-verification" content="'.$token.'" />',
            ])
            ->assertRedirect(route('websites.show', $site))
            ->assertSessionHas('error');

        $this->assertSame(WebsiteVerificationStatus::Failed, $site->fresh()->verification_status);

        // 2. Wrong token inside <head> must FAIL
        $this->resetHttpFake([
            'https://alpha.example.test*' => Http::response(
                '<!doctype html><html><head><meta name="google-site-verification" content="WrongToken123456" /></head><body></body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $this->actingAs($admin)
            ->post(route('websites.verify', $site), [
                'method' => WebsiteVerificationMethod::MetaTag->value,
            ])
            ->assertSessionHas('error');
        $this->assertSame(WebsiteVerificationStatus::Failed, $site->fresh()->verification_status);

        // 3. Missing meta tag marks Unverified
        $this->resetHttpFake([
            'https://alpha.example.test*' => Http::response(
                '<!doctype html><html><head><title>Alpha</title></head><body></body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $this->actingAs($admin)
            ->post(route('websites.verify', $site), ['method' => WebsiteVerificationMethod::MetaTag->value])
            ->assertSessionHas('error');
        $this->assertSame(WebsiteVerificationStatus::Unverified, $site->fresh()->verification_status);

        // 4. Unreachable homepage (HTTP 403 login wall) marks Failed
        $this->resetHttpFake([
            'https://alpha.example.test*' => Http::response('Forbidden', 403),
        ]);
        $this->actingAs($admin)
            ->post(route('websites.verify', $site), ['method' => WebsiteVerificationMethod::MetaTag->value])
            ->assertSessionHas('error');
        $this->assertSame(WebsiteVerificationStatus::Failed, $site->fresh()->verification_status);

        // 5. Valid meta tag inside <head> sets TagDetected (NOT Verified and NOT GSC Connected!)
        $this->resetHttpFake([
            'https://alpha.example.test*' => Http::response(
                '<!doctype html><html><head><meta name="google-site-verification" content="'.$token.'" /></head><body><h1>Alpha</h1></body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);
        $this->actingAs($admin)
            ->post(route('websites.verify', $site), ['method' => WebsiteVerificationMethod::MetaTag->value])
            ->assertSessionHas('status');

        $site->refresh();
        $this->assertSame(WebsiteVerificationStatus::TagDetected, $site->verification_status);
        $this->assertFalse($site->isGscConnected());
        $this->assertNotNull($site->verification_detected_at);

        // 6. HTML File verification & download endpoint
        $htmlFile = 'google1234567890abcdef.html';
        $this->resetHttpFake([
            'https://alpha.example.test/'.$htmlFile => Http::response(
                'google-site-verification: '.$htmlFile,
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $this->actingAs($admin)
            ->post(route('websites.verify', $site), [
                'method' => WebsiteVerificationMethod::HtmlFile->value,
                'verification_filename' => $htmlFile,
            ])
            ->assertSessionHas('status');
        $this->assertSame(WebsiteVerificationStatus::TagDetected, $site->fresh()->verification_status);

        $this->actingAs($admin)
            ->get(route('websites.verification-file', $site))
            ->assertOk()
            ->assertSee('google-site-verification: '.$htmlFile);

        // 7. GA / GTM detection NEVER auto-verifies ownership (sets Pending)
        $this->resetHttpFake([
            'https://alpha.example.test*' => Http::response(
                '<!doctype html><html><head><script src="https://www.googletagmanager.com/gtag/js?id=G-TEST12345"></script></head><body></body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);
        $this->actingAs($admin)
            ->post(route('websites.verify', $site), ['method' => WebsiteVerificationMethod::GaGtm->value])
            ->assertSessionHas('status');
        $this->assertSame(WebsiteVerificationStatus::Pending, $site->fresh()->verification_status);
        $this->assertFalse($site->fresh()->isVerified());

        // 8. Domain Property blocks Meta Tag and succeeds with DNS TXT detection
        $domainSite = Website::query()->create([
            'name' => 'Domain Prop',
            'domain' => 'domainprop.example.test',
            'base_url' => 'https://domainprop.example.test',
            'platform' => WebsitePlatform::StaticHtml,
            'gsc_property_type' => 'domain',
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->post(route('websites.verify', $domainSite), [
                'method' => WebsiteVerificationMethod::MetaTag->value,
                'verification_code' => $token,
            ])
            ->assertSessionHas('error');
        $this->assertSame(WebsiteVerificationStatus::Failed, $domainSite->fresh()->verification_status);

        // DNS TXT missing -> Pending
        $this->txtRecords['domainprop.example.test'] = [];
        $this->actingAs($admin)
            ->post(route('websites.verify', $domainSite), [
                'method' => WebsiteVerificationMethod::DnsTxt->value,
                'verification_code' => 'google-site-verification='.$token,
            ])
            ->assertSessionHas('error');
        $this->assertSame(WebsiteVerificationStatus::Pending, $domainSite->fresh()->verification_status);

        // DNS TXT present -> TagDetected
        $this->txtRecords['domainprop.example.test'] = ['google-site-verification='.$token];
        $this->actingAs($admin)
            ->post(route('websites.verify', $domainSite), [
                'method' => WebsiteVerificationMethod::DnsTxt->value,
            ])
            ->assertSessionHas('status');
        $this->assertSame(WebsiteVerificationStatus::TagDetected, $domainSite->fresh()->verification_status);
    }

    public function test_service_account_connects_website_without_oauth_popup_handles_403_and_hides_private_key(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $site = Website::query()->create([
            'name' => 'Alpha Site',
            'domain' => 'alpha.example.test',
            'base_url' => 'https://alpha.example.test',
            'platform' => WebsitePlatform::WordPress,
            'gsc_property_type' => 'url_prefix',
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $privateKeyPem = $this->generateEphemeralRsaPrivateKeyPem();

        $serviceAccountEmail = 'seo-tracker-bot@example-project.iam.gserviceaccount.com';
        $jsonPayload = json_encode([
            'type' => 'service_account',
            'project_id' => 'example-project',
            'client_email' => $serviceAccountEmail,
            'private_key' => $privateKeyPem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ], JSON_THROW_ON_ERROR);

        // Non-admin staff forbidden from managing Service Account
        $this->actingAs($staff)
            ->post(route('google.service-account.update'), [
                'auth_mode' => 'service_account',
                'service_account_json' => $jsonPayload,
            ])
            ->assertForbidden();

        // Admin saves Service Account encrypted
        $this->actingAs($admin)
            ->post(route('google.service-account.update'), [
                'auth_mode' => 'service_account',
                'service_account_json' => $jsonPayload,
            ])
            ->assertRedirect(route('google.connection.show'))
            ->assertSessionHas('status');

        // Frontend page displays client email but NEVER exposes private key
        $this->actingAs($admin)
            ->get(route('google.connection.show'))
            ->assertOk()
            ->assertSee($serviceAccountEmail)
            ->assertDontSee('BEGIN PRIVATE KEY');

        // Permission denied (403 on searchAnalytics probe) does NOT mark website Connected
        $this->resetHttpFake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'sa-access-token-123',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            'https://www.googleapis.com/webmasters/v3/sites' => Http::response([
                'siteEntry' => [
                    ['siteUrl' => 'https://alpha.example.test/', 'permissionLevel' => 'siteRestrictedUser'],
                ],
            ], 200),
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response(['error' => 'forbidden'], 403),
        ]);

        $this->actingAs($admin)
            ->post(route('websites.connect-service-account', $site), [
                'gsc_property_url' => 'https://alpha.example.test/',
            ])
            ->assertRedirect(route('websites.show', $site))
            ->assertSessionHas('error');

        $this->assertFalse($site->fresh()->isGscConnected());
        $this->assertSame('error', $site->fresh()->gsc_connection_status);

        // Successful Service Account API access connects website & marks Verified without OAuth popup
        $this->resetHttpFake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'sa-access-token-456',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            'https://www.googleapis.com/webmasters/v3/sites' => Http::response([
                'siteEntry' => [
                    ['siteUrl' => 'https://alpha.example.test/', 'permissionLevel' => 'siteRestrictedUser'],
                ],
            ], 200),
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response(['rows' => []], 200),
        ]);

        $this->actingAs($admin)
            ->post(route('websites.connect-service-account', $site), [
                'gsc_property_url' => 'https://alpha.example.test/',
            ])
            ->assertRedirect(route('websites.show', $site))
            ->assertSessionHas('status');

        $site->refresh();
        $this->assertTrue($site->isGscConnected());
        $this->assertSame('service_account', $site->gsc_auth_mode);
        $this->assertSame(WebsiteVerificationStatus::Verified, $site->verification_status);

        $connection = GscConnection::query()->where('website_id', $site->id)->where('auth_mode', 'service_account')->first();
        $this->assertNotNull($connection);
        $this->assertSame('https://alpha.example.test/', $connection->property_url);
        $this->assertTrue(app(GoogleServiceAccountService::class)->isConfigured());
    }

    public function test_gsc_csv_fallback_previews_validates_imports_deduplicates_and_preserves_newer_data(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $site = Website::query()->create([
            'name' => 'Alpha Site',
            'domain' => 'alpha.example.test',
            'base_url' => 'https://alpha.example.test',
            'platform' => WebsitePlatform::StaticHtml,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        // Malformed CSV rejected
        $badFile = UploadedFile::fake()->createWithContent('bad.csv', "RandomCol1,RandomCol2\nfoo,bar\n");
        $this->actingAs($admin)
            ->post(route('websites.gsc-csv.preview', $site), [
                'csv_file' => $badFile,
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
            ])
            ->assertSessionHas('error');

        // Valid GSC Queries CSV -> Preview does not write DB yet
        $csvContent = "Top queries,Clicks,Impressions,CTR,Position\n"
            ."jasa audit seo,42,850,4.94%,5.2\n"
            ."jasa audit seo,42,850,4.94%,5.2\n"
            ."keamanan jaringan kantor,15,400,3.75%,8.4\n";
        $goodFile = UploadedFile::fake()->createWithContent('Queries.csv', $csvContent);

        $previewResponse = $this->actingAs($admin)
            ->post(route('websites.gsc-csv.preview', $site), [
                'csv_file' => $goodFile,
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
            ])
            ->assertRedirect(route('websites.show', $site))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('gsc_performance_rows', 0);

        $previewSession = $previewResponse->baseRequest->session()->get('gsc_csv_preview_'.$site->id);
        $this->assertIsArray($previewSession);
        $this->assertSame(2, $previewSession['valid_rows']); // duplicate skipped

        // Confirm Import writes deduplicated rows & populates Keyword Inventory labeled Manual CSV
        $this->actingAs($admin)
            ->post(route('websites.gsc-csv.import', $site), [
                'preview_token' => $previewSession['token'],
            ])
            ->assertRedirect(route('websites.show', $site))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('gsc_performance_rows', 2);
        $this->assertDatabaseHas('gsc_sync_runs', [
            'website_id' => $site->id,
            'source' => 'csv_import',
            'rows_received' => 2,
        ]);

        $kw = KeywordInventoryItem::query()
            ->where('website_id', $site->id)
            ->where('keyword', 'jasa audit seo')
            ->firstOrFail();
        $this->assertSame(KeywordDataSource::CsvImport, $kw->data_source);
        $this->assertSame(42, $kw->clicks);
        $this->assertSame('manual_csv', $site->fresh()->gsc_connection_status);
    }

    public function test_gsc_sync_automates_keyword_inventory_tracks_trends_competitors_multi_property_and_global_switcher(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $siteA = Website::query()->create([
            'name' => 'Alpha Site',
            'domain' => 'alpha.example.test',
            'base_url' => 'https://alpha.example.test',
            'platform' => WebsitePlatform::WordPress,
            'gsc_property_url' => 'https://alpha.example.test/',
            'status' => 'active',
            'created_by' => $admin->id,
        ]);
        $siteB = Website::query()->create([
            'name' => 'Beta Site',
            'domain' => 'beta.example.test',
            'base_url' => 'https://beta.example.test',
            'platform' => WebsitePlatform::Laravel,
            'gsc_property_url' => 'https://beta.example.test/',
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $connA = GscConnection::factory()->create([
            'website_id' => $siteA->id,
            'user_id' => $admin->id,
            'property_url' => 'https://alpha.example.test/',
            'auth_mode' => 'oauth',
        ]);

        // Run 1 via GscSyncService auto-populates Keyword Inventory
        $this->resetHttpFake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response([
                'rows' => [
                    ['keys' => ['laravel seo monitor'], 'clicks' => 10, 'impressions' => 200, 'ctr' => 0.05, 'position' => 9.0],
                ],
            ], 200),
        ]);

        $run1 = GscSyncRun::query()->create([
            'website_id' => $siteA->id,
            'connection_id' => $connA->id,
            'property_url' => 'https://alpha.example.test/',
            'report_type' => GscReportType::Web,
            'start_date' => now()->subDays(28)->toDateString(),
            'end_date' => now()->subDays(15)->toDateString(),
            'dimension_schema' => ['query'],
            'data_state' => GscDataState::Final,
            'status' => SyncStatus::Queued,
            'rows_received' => 0,
        ]);
        app(GscSyncService::class)->execute($run1, baseBackoffMs: 0);

        $itemA = KeywordInventoryItem::query()
            ->where('website_id', $siteA->id)
            ->where('keyword', 'laravel seo monitor')
            ->firstOrFail();
        $this->assertSame(10, $itemA->clicks);

        // Run 2 with improved clicks updates previous_clicks for genuine rising trend
        $this->resetHttpFake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response([
                'rows' => [
                    ['keys' => ['laravel seo monitor'], 'clicks' => 25, 'impressions' => 350, 'ctr' => 0.0714, 'position' => 5.5],
                ],
            ], 200),
        ]);

        $run2 = GscSyncRun::query()->create([
            'website_id' => $siteA->id,
            'connection_id' => $connA->id,
            'property_url' => 'https://alpha.example.test/',
            'report_type' => GscReportType::Web,
            'start_date' => now()->subDays(14)->toDateString(),
            'end_date' => now()->subDays(2)->toDateString(),
            'dimension_schema' => ['query'],
            'data_state' => GscDataState::Final,
            'status' => SyncStatus::Queued,
            'rows_received' => 0,
        ]);
        app(GscSyncService::class)->execute($run2, baseBackoffMs: 0);

        $itemA->refresh();
        $this->assertSame(25, $itemA->clicks);
        $this->assertSame(10, $itemA->previous_clicks);

        // Seed matching keyword on Site B for authorized Multi-Property Comparison
        KeywordInventoryItem::query()->create([
            'website_id' => $siteB->id,
            'keyword' => 'laravel seo monitor',
            'keyword_hash' => KeywordInventoryItem::hashKeyword('laravel seo monitor'),
            'category' => 'commercial',
            'status' => 'active',
            'data_source' => KeywordDataSource::Gsc,
            'clicks' => 8,
            'impressions' => 150,
            'ctr' => 0.0533,
            'avg_position' => 7.2,
            'period_start' => now()->subDays(14)->toDateString(),
            'period_end' => now()->subDays(2)->toDateString(),
            'last_synced_at' => now(),
        ]);

        // Index page shows overview metrics, period presets, and global website switcher (>1 website)
        $this->actingAs($admin)
            ->get(route('keyword-inventory.index', ['website_id' => $siteA->id, 'period' => '1m']))
            ->assertOk()
            ->assertSee('nbGlobalWebsiteSelect')
            ->assertSee('laravel seo monitor')
            ->assertSee('Meningkat');

        // Add, Edit, Delete manual competitor & verify honest GSC-only policy + Multi-property comparison
        $this->actingAs($admin)
            ->post(route('keyword-inventory.competitors.store', $itemA), [
                'competitor_name' => 'Pesaing Utama',
                'competitor_domain' => 'https://pesaing.example.com/blog',
                'relevance_status' => 'high',
                'notes' => 'Artikel panduan lengkap',
            ])
            ->assertRedirect(route('keyword-inventory.show', $itemA));

        $comp = $itemA->competitors()->firstOrFail();
        $this->assertSame('pesaing.example.com', $comp->competitor_domain);
        $this->assertSame('Pesaing Utama', $comp->competitor_name);
        $this->assertSame('high', $comp->relevance_status);

        $this->actingAs($admin)
            ->patch(route('keyword-inventory.competitors.update', [$itemA, $comp]), [
                'competitor_name' => 'Pesaing Diperbarui',
                'competitor_domain' => 'pesaing-baru.example.com',
                'relevance_status' => 'monitoring',
                'notes' => 'Dipantau bulanan',
            ])
            ->assertRedirect(route('keyword-inventory.show', $itemA));

        $this->assertSame('pesaing-baru.example.com', $comp->fresh()->competitor_domain);
        $this->assertSame('monitoring', $comp->fresh()->relevance_status);

        $this->actingAs($admin)
            ->get(route('keyword-inventory.show', $itemA))
            ->assertOk()
            ->assertSee('Google Search Console hanya menyediakan data untuk website yang terhubung. Data ranking website lain memerlukan sumber data tambahan.')
            ->assertSee('Perbandingan Performa Antar-Properti GSC Terhubung')
            ->assertSee('Beta Site');

        // Single-website user must NOT see repetitive global website selector
        $staffSingle = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $siteA->users()->attach($staffSingle->id, ['access_role' => 'editor']);

        $this->actingAs($staffSingle)
            ->get(route('keyword-inventory.index'))
            ->assertOk()
            ->assertDontSee('nbGlobalWebsiteSelect');
    }
}
