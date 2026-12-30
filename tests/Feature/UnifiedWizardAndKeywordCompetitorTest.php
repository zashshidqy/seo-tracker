<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\GscConnectionStatus;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Enums\WebsitePlatform;
use App\Models\Article;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\KeywordInventoryItem;
use App\Models\KeywordPageComparison;
use App\Models\User;
use App\Models\Website;
use App\Services\Dashboard\DashboardSummaryService;
use App\Services\Google\OAuth\GoogleOAuthService;
use App\Services\Google\OAuth\GscConnectionStatusService;
use App\Services\Keywords\KeywordInventoryService;
use App\Services\Seo\Crawler\DnsResolverInterface;
use App\Services\Serp\SerpDomainClassifier;
use App\Services\Serp\SerperSerpProvider;
use App\Services\Serp\SerpProviderConfigService;
use App\Services\Serp\SerpSnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class UnifiedWizardAndKeywordCompetitorTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspaceAndWebsite(string $domain = 'asatechid.com'): array
    {
        $company = Company::query()->create([
            'name' => 'PT Asatech',
            'slug' => 'pt-asatech-'.strtolower(Str::random(4)),
            'status' => 'active',
        ]);

        $admin = User::factory()->create([
            'email' => 'admin@seotracker.local',
            'role' => UserRole::Admin,
            'is_master_admin' => true,
            'active_company_id' => $company->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        CompanyMembership::query()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'role' => CompanyRole::CompanyAdmin,
            'is_active' => true,
        ]);

        $website = Website::query()->create([
            'company_id' => $company->id,
            'name' => 'Asatech Web',
            'domain' => $domain,
            'base_url' => 'https://'.$domain,
            'platform' => WebsitePlatform::WordPress,
            'gsc_property_type' => 'url_prefix',
            'gsc_connection_status' => 'not_connected',
            'created_by' => $admin->id,
        ]);

        $website->users()->syncWithoutDetaching([$admin->id => ['access_role' => 'owner']]);

        return [$company, $admin, $website];
    }

    public function test_gsc_status_single_source_of_truth_prevents_topbar_mismatch_and_never_leaks_local_email(): void
    {
        [$company, $admin, $website] = $this->createWorkspaceAndWebsite();

        // Simulate legacy broken state: an old revoked/expired GscConnection without google_email owned by admin@seotracker.local
        $staleConn = GscConnection::factory()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'google_email' => null,
            'google_name' => null,
            'property_url' => 'https://asatechid.com/',
            'auth_mode' => 'oauth',
            'connection_status' => GscConnectionStatus::AccessRevoked->value,
            'last_error_message' => 'Akses akun Google telah dicabut.',
            'disconnected_at' => null,
        ]);

        // NEVER display local user email (admin@seotracker.local) as the Google account!
        $this->assertNull($staleConn->verifiedGoogleEmail());
        $this->assertStringNotContainsString('admin@seotracker.local', $staleConn->displayAccount());

        // Single source of truth: Website is Not Connected -> Topbar MUST NOT say "GSC: Terhubung"!
        $statusService = app(GscConnectionStatusService::class);
        $websiteStatus = $statusService->resolveForWebsite($website);
        $topbarStatus = app(DashboardSummaryService::class)->getTopbarGscStatus($website, $company);

        $this->assertFalse($websiteStatus['connected']);
        $this->assertFalse($topbarStatus['connected']);
        $this->assertSame('GSC: Belum Terhubung', $topbarStatus['label']);

        // Even when linked to a revoked connection, status MUST report Access Revoked everywhere (never green Connected!)
        $website->update([
            'gsc_connection_id' => $staleConn->id,
            'gsc_property_url' => 'https://asatechid.com/',
            'gsc_connection_status' => 'connected',
        ]);

        $revokedStatus = $statusService->resolveForWebsite($website->fresh());
        $topbarRevoked = app(DashboardSummaryService::class)->getTopbarGscStatus($website->fresh(), $company);
        $this->assertFalse($revokedStatus['connected']);
        $this->assertSame(GscConnectionStatus::AccessRevoked, $revokedStatus['status']);
        $this->assertSame('GSC: Akses Dicabut', $topbarRevoked['label']);
    }

    public function test_unified_4_step_website_and_google_wizard_completes_without_second_wizard(): void
    {
        Queue::fake();
        config([
            'services.google.client_id' => 'unified-client.apps.googleusercontent.com',
            'services.google.client_secret' => 'unified-secret',
            'services.google.redirect' => 'http://127.0.0.1:8000/google/callback',
            'services.google.scopes' => [GoogleOAuthService::READONLY_SCOPE],
        ]);

        [$company, $admin, $website] = $this->createWorkspaceAndWebsite('unified.example.com');

        // Step 1 -> 2 -> 3 -> 4 all live under ONE unified wizard with ONE progress bar
        $this->actingAs($admin)
            ->get(route('websites.create'))
            ->assertOk()
            ->assertSee('Langkah 1 dari 4 — Informasi Website')
            ->assertSee('Website mana yang ingin Anda kelola?');

        $this->actingAs($admin)
            ->get(route('websites.show', ['website' => $website, 'step' => 2]))
            ->assertOk()
            ->assertSee('Langkah 2 dari 4 — Verifikasi Website');

        $this->actingAs($admin)
            ->get(route('websites.show', ['website' => $website, 'step' => 3]))
            ->assertOk()
            ->assertSee('Langkah 3 dari 4 — Google Search Console')
            ->assertSee('Connect Google')
            ->assertSee('Skip for Now');

        // Legacy /websites/{id}/google/wizard redirects cleanly into Step 3 of the SAME unified wizard
        $this->actingAs($admin)
            ->get(route('websites.google.wizard', $website))
            ->assertRedirect(route('websites.show', ['website' => $website, 'step' => 3]));

        // Step 4 Finish Setup & Start Analysis saves crawl_settings and opens Website Overview
        $this->actingAs($admin)
            ->post(route('websites.finish-setup', $website), [
                'crawl_scope' => 'articles_only',
                'max_urls' => 150,
                'include_paths' => '/artikel/, /layanan/',
                'exclude_paths' => '/wp-admin/',
            ])
            ->assertRedirect(route('websites.show', ['website' => $website, 'view' => 'overview']));

        $website->refresh();
        $this->assertSame('articles_only', $website->crawl_settings['scope']);
        $this->assertSame(150, $website->crawl_settings['max_urls']);
        $this->assertNotEmpty($website->crawl_settings['setup_completed_at']);
    }

    public function test_keyword_inventory_tracks_all_own_pages_without_yoast_focus_keyphrase_dependency(): void
    {
        [$company, $admin, $website] = $this->createWorkspaceAndWebsite('asatechid.com');

        // Only ONE of the 3 URLs has a Yoast Focus Keyphrase — the other 2 have NONE!
        Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'title' => 'Jasa Pembuatan Website Perusahaan',
            'normalized_url' => 'https://asatechid.com/jasa-pembuatan-website',
            'focus_keyword' => 'jasa pembuatan website perusahaan',
            'is_active' => true,
        ]);

        $conn = GscConnection::factory()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'property_url' => 'https://asatechid.com/',
        ]);

        $syncRun = GscSyncRun::query()->create([
            'website_id' => $website->id,
            'connection_id' => $conn->id,
            'property_url' => 'https://asatechid.com/',
            'report_type' => GscReportType::Web,
            'start_date' => now()->subDays(28)->toDateString(),
            'end_date' => now()->subDays(2)->toDateString(),
            'dimension_schema' => ['query', 'page'],
            'status' => SyncStatus::Completed,
            'rows_received' => 3,
        ]);

        $pages = [
            ['url' => 'https://asatechid.com/jasa-pembuatan-website', 'clicks' => 20, 'impressions' => 300, 'pos' => 4.2],
            ['url' => 'https://asatechid.com/artikel/panduan-memilih-website-perusahaan', 'clicks' => 10, 'impressions' => 200, 'pos' => 8.1],
            ['url' => 'https://asatechid.com/layanan/web-development', 'clicks' => 5, 'impressions' => 150, 'pos' => 13.4],
        ];

        foreach ($pages as $p) {
            GscPerformanceRow::query()->create([
                'connection_id' => $conn->id,
                'sync_run_id' => $syncRun->id,
                'property_url' => 'https://asatechid.com/',
                'property_hash' => GscPerformanceRow::hashProperty('https://asatechid.com/'),
                'report_type' => 'web',
                'start_date' => $syncRun->start_date->toDateString(),
                'end_date' => $syncRun->end_date->toDateString(),
                'dimension_schema' => ['query', 'page'],
                'dimensions' => ['query' => 'jasa pembuatan website perusahaan', 'page' => $p['url']],
                'dimensions_hash' => GscPerformanceRow::hashDimensions(['query', 'page'], ['query' => 'jasa pembuatan website perusahaan', 'page' => $p['url']]),
                'clicks' => $p['clicks'],
                'impressions' => $p['impressions'],
                'ctr' => $p['clicks'] / $p['impressions'],
                'position' => $p['pos'],
            ]);
        }

        app(KeywordInventoryService::class)->syncForWebsite($website, $admin);

        $item = KeywordInventoryItem::query()
            ->where('website_id', $website->id)
            ->where('keyword', 'jasa pembuatan website perusahaan')
            ->firstOrFail();

        // ALL 3 own website pages are recorded regardless of Yoast Focus Keyphrase!
        $this->assertSame(3, $item->own_pages_count);
        $this->assertCount(3, $item->pageAppearances);

        $this->actingAs($admin)
            ->get(route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'own-pages']))
            ->assertOk()
            ->assertSee('Page found for this keyword')
            ->assertSee('/jasa-pembuatan-website')
            ->assertSee('/artikel/panduan-memilih-website-perusahaan')
            ->assertSee('/layanan/web-development');
    }

    public function test_serp_provider_unconfigured_configured_domain_classification_and_manual_import(): void
    {
        [$company, $admin, $website] = $this->createWorkspaceAndWebsite('asatechid.com');

        $item = KeywordInventoryItem::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'keyword' => 'jasa keamanan jaringan',
            'keyword_hash' => KeywordInventoryItem::hashKeyword('jasa keamanan jaringan'),
            'category' => 'commercial',
            'status' => 'active',
            'data_source' => 'manual',
            'created_by' => $admin->id,
        ]);

        // 1. Unconfigured SERP provider returns honest message & never fabricates ranking
        $unconf = app(SerpSnapshotService::class)->captureFromProvider($item);
        $this->assertFalse($unconf['ok']);
        $this->assertStringContainsString('SERP provider belum dikonfigurasi', $unconf['message']);
        $this->assertNull($item->fresh()->best_own_position);

        // 2. Domain classifier handles www, subdomain, and rejects lookalike domains strictly
        $classifier = app(SerpDomainClassifier::class);
        $this->assertSame('own_website', $classifier->classify($website, 'https://www.asatechid.com/layanan')['category']);
        $this->assertSame('own_website', $classifier->classify($website, 'https://blog.asatechid.com/artikel')['category']);
        $this->assertSame('competitor', $classifier->classify($website, 'https://notasatechid.com/jasa')['category']);

        // 3. Master Admin configures Serper.dev encrypted API key & enables provider
        $this->actingAs($admin)
            ->put(route('master-admin.serp-provider.update'), [
                'provider' => 'serper',
                'enabled' => '1',
                'api_key' => 'serper-secret-key-xyz',
                'monthly_limit' => 100,
                'results_limit' => 20,
                'cost_per_request_usd' => 0.001,
            ])
            ->assertRedirect(route('master-admin.serp-provider.index'));

        $rawCreds = (string) DB::table('serp_provider_configs')->where('identifier', 'serper')->value('credentials');
        $this->assertNotSame('', $rawCreds);
        $this->assertStringNotContainsString('serper-secret-key-xyz', $rawCreds);

        // 4. Refresh SERP via provider excludes ads, records own pages + competitors, increments usage
        Http::fake([
            SerperSerpProvider::ENDPOINT => Http::response([
                'ads' => [
                    ['position' => 1, 'link' => 'https://ad-sponsor.example.com/', 'title' => 'Sponsored Ad'],
                ],
                'organic' => [
                    ['position' => 1, 'link' => 'https://kompetitor-utama.co.id/keamanan-jaringan', 'title' => 'Jasa Keamanan Jaringan #1', 'snippet' => 'Solusi keamanan'],
                    ['position' => 4, 'link' => 'https://asatechid.com/layanan/keamanan-jaringan', 'title' => 'Layanan Keamanan Asatech', 'snippet' => 'Asatech Indonesia'],
                    ['position' => 9, 'link' => 'https://asatechid.com/artikel/tips-firewall', 'title' => 'Tips Firewall Perusahaan', 'snippet' => 'Panduan firewall'],
                ],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->post(route('keyword-inventory.serp.refresh', $item))
            ->assertRedirect(route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'competitors']));

        $item->refresh();
        $this->assertSame(4, $item->best_own_position);
        $this->assertSame(2, $item->own_pages_count);
        $this->assertSame(1, $item->competitors_count);
        $this->assertSame(1, app(SerpProviderConfigService::class)->monthlyUsed());
        $this->assertDatabaseMissing('keyword_serp_results', ['domain' => 'ad-sponsor.example.com']);
    }

    public function test_compare_own_page_vs_competitor_handles_crawled_uncrawlable_ai_failure_and_export(): void
    {
        [$company, $admin, $website] = $this->createWorkspaceAndWebsite('asatechid.com');

        // Mock DNS resolver to public IP so SSRF guard passes in offline test env
        $this->app->bind(DnsResolverInterface::class, static fn () => new class implements DnsResolverInterface
        {
            public function resolveAll(string $host): array
            {
                return ['93.184.216.34'];
            }
        });

        $item = KeywordInventoryItem::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'keyword' => 'jasa pembuatan website',
            'keyword_hash' => KeywordInventoryItem::hashKeyword('jasa pembuatan website'),
            'category' => 'commercial',
            'status' => 'active',
            'data_source' => 'manual',
            'created_by' => $admin->id,
        ]);

        Http::fake([
            'https://asatechid.com/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://kompetitor.example.com/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://blocked.example.com/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://asatechid.com/layanan-web' => Http::response(
                '<html><head><title>Layanan Web Perusahaan</title></head><body><main><h1>Layanan Web</h1><h2>Paket Dasar</h2><p>Kami membantu pembuatan website bisnis Anda.</p><img src="/a.jpg"></main></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
            'https://kompetitor.example.com/jasa-website' => Http::response(
                '<html><head><title>Jasa Pembuatan Website Profesional</title><meta name="description" content="Jasa pembuatan website bisnis terbaik."><script type="application/ld+json">{"@type":"FAQPage"}</script></head><body><main><h1>Jasa Pembuatan Website</h1><h2>Harga Paket Website</h2><h2>Portofolio Klien</h2><h2>FAQ Pembuatan Website</h2><p>Panduan lengkap memilih vendor website perusahaan beserta estimasi biaya dan waktu pengerjaan proyek.</p></main></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
            'https://blocked.example.com/paywall' => Http::response('Forbidden', 403, ['Content-Type' => 'text/html']),
        ]);

        $res = $this->actingAs($admin)->post(route('keyword-inventory.compare.store', $item), [
            'own_url' => 'https://asatechid.com/layanan-web',
            'competitor_urls' => [
                'https://kompetitor.example.com/jasa-website',
                'https://blocked.example.com/paywall',
            ],
        ]);

        $comparison = KeywordPageComparison::query()->firstOrFail();
        $res->assertRedirect(route('keyword-inventory.compare.show', [$item, $comparison]));
        $this->assertSame('partial', $comparison->status);
        $this->assertSame('crawled', $comparison->own_crawl_data['crawl_status']);
        $this->assertSame('crawled', $comparison->competitor_crawl_data[0]['crawl_status']);
        $this->assertSame('could_not_be_crawled', $comparison->competitor_crawl_data[1]['crawl_status']);

        // View comparison page shows factual gaps, uncrawlable badge, and no fake ranking claims
        $this->actingAs($admin)
            ->get(route('keyword-inventory.compare.show', [$item, $comparison]))
            ->assertOk()
            ->assertSee('Potential Content Gap')
            ->assertSee('Could Not Be Crawled')
            ->assertSee('Export Comparison Report')
            ->assertDontSee('alasan pasti kompetitor mendapat ranking lebih tinggi');

        // Trigger AI analysis when Gemini not configured -> fails honestly and keeps comparison intact
        config(['ai.gemini.api_key' => '']);
        $this->actingAs($admin)
            ->post(route('keyword-inventory.compare.ai', [$item, $comparison]))
            ->assertRedirect(route('keyword-inventory.compare.show', [$item, $comparison]));
        $this->assertSame('failed', $comparison->fresh()->ai_analysis['status']);

        // Export comparison report returns valid Markdown download
        $export = $this->actingAs($admin)
            ->get(route('keyword-inventory.compare.export', [$item, $comparison]));
        $export->assertOk();
        $this->assertStringContainsString('# Laporan Perbandingan Halaman SEO', (string) $export->getContent());
        $this->assertStringContainsString('https://asatechid.com/layanan-web', (string) $export->getContent());
    }
}
