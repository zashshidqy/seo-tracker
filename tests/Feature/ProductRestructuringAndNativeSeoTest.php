<?php

namespace Tests\Feature;

use App\Enums\AuditStatus;
use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\GscReportType;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use App\Models\Article;
use App\Models\Audit;
use App\Models\AuditCheck;
use App\Models\Company;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\KeywordInventoryItem;
use App\Models\KeywordSerpSnapshot;
use App\Models\SeoImprovementLog;
use App\Models\SeoIssue;
use App\Models\User;
use App\Models\Website;
use App\Services\Google\SearchConsole\GscPerformanceQueryService;
use App\Services\Seo\NativeSeoIntelligenceService;
use App\Services\Seo\SeoImprovementTrackingService;
use App\Services\Serp\SerpProviderConfigService;
use App\Services\Serp\SerpSnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductRestructuringAndNativeSeoTest extends TestCase
{
    use RefreshDatabase;

    private function setupTenantFixture(): array
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $company = Company::query()->create([
            'name' => 'PT Nusantara Digital',
            'slug' => 'pt-nusantara-digital',
            'status' => 'active',
            'owner_user_id' => $admin->id,
        ]);
        $admin->forceFill(['active_company_id' => $company->id])->save();
        $company->users()->syncWithoutDetaching([$admin->id => ['role' => 'company_admin', 'is_active' => true]]);

        $website = Website::query()->create([
            'company_id' => $company->id,
            'name' => 'Nusantara Web',
            'domain' => 'nusantara.example',
            'base_url' => 'https://nusantara.example',
            'platform' => 'custom_php',
            'verification_status' => 'verified',
            'verified_at' => now(),
            'is_active' => true,
        ]);

        return [$admin, $company, $website];
    }

    public function test_sidebar_clicking_website_connections_or_users_does_not_open_system_and_settings_accordion(): void
    {
        [$admin] = $this->setupTenantFixture();

        foreach ([route('websites.index') => 'Website Connections', route('users.index') => 'User Management'] as $url => $expectedLabel) {
            $response = $this->actingAs($admin)->get($url);
            $response->assertOk();

            $html = (string) $response->getContent();
            $this->assertSame(1, substr_count($html, 'aria-current="page"'), "Expected exactly 1 active link on {$url}");
            $this->assertStringContainsString($expectedLabel, $html);

            // System & Settings submenu MUST remain collapsed (d-none) and aria-expanded="false"
            $this->assertMatchesRegularExpression(
                '/data-nav-accordion="nbAdminSettingsSubmenu"[\s\S]*?aria-expanded="false"/m',
                $html,
                "System & Settings must NOT open when visiting {$url}."
            );
            $this->assertStringContainsString('id="nbAdminSettingsSubmenu" class="nb-nav-submenu d-none"', $html);
        }

        // Visiting an item INSIDE System & Settings (e.g. /settings) SHOULD expand it
        $settingsResponse = $this->actingAs($admin)->get(route('settings.edit'));
        $settingsResponse->assertOk();
        $settingsHtml = (string) $settingsResponse->getContent();
        $this->assertMatchesRegularExpression(
            '/data-nav-accordion="nbAdminSettingsSubmenu"[\s\S]*?aria-expanded="true"/m',
            $settingsHtml
        );
    }

    public function test_native_seo_intelligence_engine_classifies_universal_pages_and_renders_five_pillars_without_yoast(): void
    {
        [$admin, $company, $website] = $this->setupTenantFixture();

        $blog = Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'title' => 'Panduan Audit SEO Mandiri',
            'normalized_url' => 'https://nusantara.example/blog/panduan-audit-seo',
            'wp_post_type' => 'post',
            'focus_keyword' => null,
            'is_active' => true,
        ]);

        $service = Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'title' => 'Layanan Konsultasi Keamanan',
            'normalized_url' => 'https://nusantara.example/layanan/konsultasi-keamanan',
            'wp_post_type' => 'custom',
            'focus_keyword' => null,
            'is_active' => true,
        ]);

        $product = Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'title' => 'Kamera CCTV Pro X',
            'normalized_url' => 'https://nusantara.example/produk/kamera-cctv-pro-x',
            'wp_post_type' => 'custom',
            'focus_keyword' => null,
            'is_active' => true,
        ]);

        $about = Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'title' => 'Tentang Perusahaan',
            'normalized_url' => 'https://nusantara.example/tentang',
            'wp_post_type' => 'custom',
            'focus_keyword' => null,
            'is_active' => true,
        ]);

        $audit = Audit::factory()->create([
            'company_id' => $company->id,
            'article_id' => $blog->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 76.5,
            'coverage_pct' => 100.0,
            'completed_at' => now(),
        ]);

        AuditCheck::factory()->create([
            'audit_id' => $audit->id,
            'category' => CheckCategory::Technical,
            'check_key' => 'canonical_tag',
            'status' => CheckStatus::Pass,
            'score_awarded' => 10,
            'score_possible' => 10,
            'message' => 'Canonical tag valid.',
        ]);

        AuditCheck::factory()->create([
            'audit_id' => $audit->id,
            'category' => CheckCategory::Metadata,
            'check_key' => 'meta_description_length',
            'status' => CheckStatus::Fail,
            'score_awarded' => 0,
            'score_possible' => 10,
            'message' => 'Meta description kosong.',
            'recommendation' => 'Tambahkan meta description 120–160 karakter.',
        ]);

        SeoIssue::factory()->create([
            'company_id' => $company->id,
            'audit_id' => $audit->id,
            'issue_key' => 'meta_description_length',
            'severity' => IssueSeverity::High,
            'status' => IssueStatus::Open,
            'title' => 'Meta description kosong',
        ]);

        $engine = app(NativeSeoIntelligenceService::class);
        $this->assertSame('articles', $engine->classifyPageType($blog));
        $this->assertSame('services', $engine->classifyPageType($service));
        $this->assertSame('products', $engine->classifyPageType($product));
        $this->assertSame('pages', $engine->classifyPageType($about));

        $overview = $engine->websiteOverview($company, $website);
        $this->assertSame(4, $overview['total_pages']);
        $this->assertCount(5, $overview['pillars']);
        $this->assertStringContainsString('BUKAN Google Ranking Score', $overview['disclaimer']);

        $this->actingAs($admin)
            ->get(route('seo-analysis.index'))
            ->assertOk()
            ->assertSee('Native SEO Intelligence Engine')
            ->assertSee('Technical Health')
            ->assertSee('On-Page Health')
            ->assertSee('Content Signals')
            ->assertSee('Website Architecture')
            ->assertSee('Search Performance');

        $this->actingAs($admin)
            ->get(route('articles.show', $blog))
            ->assertOk()
            ->assertSee('Temuan Audit SEO Mandiri')
            ->assertSee('SEO Improvement Tracking');
    }

    public function test_weekly_serp_movement_compares_strictly_same_context_and_never_outputs_position_zero(): void
    {
        [, $company, $website] = $this->setupTenantFixture();

        $item = KeywordInventoryItem::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'keyword' => 'jasa audit seo jakarta',
            'normalized_keyword' => 'jasa audit seo jakarta',
            'keyword_hash' => KeywordInventoryItem::hashKeyword('jasa audit seo jakarta'),
            'category' => KeywordCategory::Transactional,
            'data_source' => KeywordDataSource::Manual,
            'status' => 'active',
        ]);

        // Older Desktop ID snapshot: position #9
        KeywordSerpSnapshot::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'keyword_inventory_item_id' => $item->id,
            'provider' => 'serper',
            'country' => 'ID',
            'language' => 'id',
            'device' => 'desktop',
            'results_limit' => 20,
            'status' => 'completed',
            'best_own_position' => 9,
            'checked_at' => now()->subDays(7),
        ]);

        // Different context (Mobile) — MUST NOT be mixed into Desktop comparison!
        KeywordSerpSnapshot::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'keyword_inventory_item_id' => $item->id,
            'provider' => 'serper',
            'country' => 'ID',
            'language' => 'id',
            'device' => 'mobile',
            'results_limit' => 20,
            'status' => 'completed',
            'best_own_position' => 18,
            'checked_at' => now()->subDays(2),
        ]);

        // Current Desktop ID snapshot: position #4 (improved by 5!)
        KeywordSerpSnapshot::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'keyword_inventory_item_id' => $item->id,
            'provider' => 'serper',
            'country' => 'ID',
            'language' => 'id',
            'device' => 'desktop',
            'results_limit' => 20,
            'status' => 'completed',
            'best_own_position' => 4,
            'checked_at' => now(),
        ]);

        $service = app(SerpSnapshotService::class);
        $desktopMove = $service->compareWeeklyMovement($item, 'ID', 'id', 'desktop');

        $this->assertSame('compared', $desktopMove['status']);
        $this->assertSame(9, $desktopMove['previous_position']);
        $this->assertSame(4, $desktopMove['current_position']);
        $this->assertSame(5, $desktopMove['delta']);
        $this->assertSame('Naik 5 posisi', $desktopMove['movement_label']);

        // Mobile has only 1 snapshot so far -> insufficient_history (NOT compared against Desktop!)
        $mobileMove = $service->compareWeeklyMovement($item, 'ID', 'id', 'mobile');
        $this->assertSame('insufficient_history', $mobileMove['status']);
        $this->assertSame(18, $mobileMove['current_position']);
        $this->assertNull($mobileMove['previous_position']);
    }

    public function test_weekly_serp_tracking_command_is_safe_noop_when_unconfigured_and_runs_when_enabled(): void
    {
        [$admin, $company, $website] = $this->setupTenantFixture();

        KeywordInventoryItem::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'keyword' => 'pasang cctv kantor',
            'normalized_keyword' => 'pasang cctv kantor',
            'keyword_hash' => KeywordInventoryItem::hashKeyword('pasang cctv kantor'),
            'category' => KeywordCategory::Transactional,
            'data_source' => KeywordDataSource::Manual,
            'status' => 'active',
        ]);

        // 1. Default unconfigured -> safe no-op
        $this->artisan('app:run-weekly-serp-tracking')
            ->expectsOutputToContain('Weekly SERP tracking dilewati')
            ->assertExitCode(0);

        $this->assertSame(0, KeywordSerpSnapshot::query()->count());

        // 2. Enable Serper + fake response -> captures snapshot & honors idempotency
        app(SerpProviderConfigService::class)->saveConfig(
            provider: 'serper',
            enabled: true,
            apiKey: 'fake-serper-key-for-test',
            monthlyLimit: 100,
            resultsLimit: 20,
            costPerRequestUsd: 0.001,
            actor: $admin,
        );

        Http::fake([
            'https://google.serper.dev/search' => Http::response([
                'organic' => [
                    ['position' => 1, 'link' => 'https://kompetitor-a.example/cctv', 'title' => 'Kompetitor A'],
                    ['position' => 3, 'link' => 'https://nusantara.example/layanan/cctv', 'title' => 'Nusantara CCTV'],
                ],
            ], 200),
        ]);

        $this->artisan('app:run-weekly-serp-tracking --limit=10')
            ->expectsOutputToContain('1 diperiksa, 0 dilewati (<6 hari), 0 gagal')
            ->assertExitCode(0);

        $this->assertSame(1, KeywordSerpSnapshot::query()->count());

        // Second immediate run skips because checked within last 6 days
        $this->artisan('app:run-weekly-serp-tracking --limit=10')
            ->expectsOutputToContain('0 diperiksa, 1 dilewati (<6 hari), 0 gagal')
            ->assertExitCode(0);

        // Master Admin Test Connection works cleanly
        $masterAdmin = User::factory()->create([
            'is_master_admin' => true,
            'is_active' => true,
        ]);
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.serp-provider.test'))
            ->assertRedirect(route('master-admin.serp-provider.index'))
            ->assertSessionHas('status');
    }

    public function test_gsc_weekly_complete_days_comparison_handles_lag_and_incomplete_coverage_honestly(): void
    {
        [$admin, $company] = $this->setupTenantFixture();

        $connection = GscConnection::factory()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'connection_status' => 'connected',
            'property_url' => 'https://nusantara.example/',
            'connected_at' => now(),
        ]);

        $propertyHash = GscPerformanceRow::hashProperty('https://nusantara.example/');

        // Seed 7 complete days for latest window (D-9 .. D-3) and 5 days for previous window (incomplete!)
        for ($i = 3; $i <= 9; $i++) {
            $date = now()->subDays($i)->toDateString();
            GscPerformanceRow::query()->create([
                'connection_id' => $connection->id,
                'sync_run_id' => null,
                'property_url' => 'https://nusantara.example/',
                'property_hash' => $propertyHash,
                'report_type' => GscReportType::Web->value,
                'dimension_schema' => ['date'],
                'dimensions' => ['date' => $date],
                'start_date' => $date,
                'end_date' => $date,
                'clicks' => 20,
                'impressions' => 400,
                'ctr' => 0.05,
                'position' => 6.0,
            ]);
        }

        for ($i = 10; $i <= 14; $i++) {
            $date = now()->subDays($i)->toDateString();
            GscPerformanceRow::query()->create([
                'connection_id' => $connection->id,
                'sync_run_id' => null,
                'property_url' => 'https://nusantara.example/',
                'property_hash' => $propertyHash,
                'report_type' => GscReportType::Web->value,
                'dimension_schema' => ['date'],
                'dimensions' => ['date' => $date],
                'start_date' => $date,
                'end_date' => $date,
                'clicks' => 10,
                'impressions' => 200,
                'ctr' => 0.05,
                'position' => 8.0,
            ]);
        }

        $comparison = app(GscPerformanceQueryService::class)->buildWeeklyComparison($connection, GscReportType::Web);

        $this->assertTrue($comparison['available']);
        $win7 = $comparison['windows']['7d'];
        $this->assertSame(140, $win7['current']['clicks']);
        $this->assertSame(50, $win7['previous']['clicks']);
        $this->assertSame(90, $win7['clicks_delta']);
        $this->assertTrue($win7['is_incomplete']);
        $this->assertNotNull($win7['incomplete_warning']);
    }

    public function test_competitor_intelligence_overview_aggregates_real_serp_snapshots_and_supports_track_ignore(): void
    {
        [$admin, $company, $website] = $this->setupTenantFixture();

        $item = KeywordInventoryItem::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'keyword' => 'sistem keamanan gedung',
            'normalized_keyword' => 'sistem keamanan gedung',
            'keyword_hash' => KeywordInventoryItem::hashKeyword('sistem keamanan gedung'),
            'category' => KeywordCategory::Informational,
            'data_source' => KeywordDataSource::Manual,
            'status' => 'active',
        ]);

        app(SerpSnapshotService::class)->persistSnapshotResults(
            item: $item,
            providerKey: 'manual_import',
            results: [
                ['position' => 1, 'url' => 'https://rival-alpha.example/keamanan', 'title' => 'Rival Alpha'],
                ['position' => 4, 'url' => 'https://nusantara.example/blog/keamanan', 'title' => 'Nusantara'],
                ['position' => 7, 'url' => 'https://rival-beta.example/artikel', 'title' => 'Rival Beta'],
            ],
        );

        $this->actingAs($admin)
            ->get(route('competitors.index'))
            ->assertOk()
            ->assertSee('rival-alpha.example')
            ->assertSee('rival-beta.example')
            ->assertSee('Compare Page');

        $this->actingAs($admin)
            ->post(route('competitors.toggle-domain'), [
                'domain' => 'rival-alpha.example',
                'action' => 'track',
                'sample_keyword_id' => $item->id,
            ])
            ->assertRedirect(route('competitors.index'));

        $this->actingAs($admin)
            ->post(route('competitors.toggle-domain'), [
                'domain' => 'rival-beta.example',
                'action' => 'ignore',
            ])
            ->assertRedirect(route('competitors.index'));

        // Ignored domain is hidden from the competitor table by default, tracked domain shows Tracked badge
        $response = $this->actingAs($admin)
            ->get(route('competitors.index'))
            ->assertOk()
            ->assertSee('rival-alpha.example')
            ->assertSee('Tracked');

        // Verify rival-beta.example is not rendered as a table row (even if mentioned in flash message)
        $this->assertStringNotContainsString('<span class="fw-bold">rival-beta.example</span>', (string) $response->getContent());
    }

    public function test_seo_improvement_tracking_records_baseline_and_validates_observed_improvement(): void
    {
        [$admin, $company, $website] = $this->setupTenantFixture();

        $article = Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'title' => 'Cara Memilih CCTV Outdoor',
            'normalized_url' => 'https://nusantara.example/blog/cctv-outdoor',
        ]);

        $baselineAudit = Audit::factory()->create([
            'company_id' => $company->id,
            'article_id' => $article->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 62.0,
            'coverage_pct' => 100.0,
            'completed_at' => now()->subDay(),
        ]);

        AuditCheck::factory()->create([
            'audit_id' => $baselineAudit->id,
            'category' => CheckCategory::Metadata,
            'check_key' => 'meta_description_length',
            'status' => CheckStatus::Fail,
            'score_awarded' => 0,
            'score_possible' => 10,
            'message' => 'Meta description kosong.',
        ]);

        $issue = SeoIssue::factory()->create([
            'company_id' => $company->id,
            'audit_id' => $baselineAudit->id,
            'issue_key' => 'meta_description_length',
            'severity' => IssueSeverity::High,
            'status' => IssueStatus::Open,
            'title' => 'Meta description kosong',
        ]);

        $this->actingAs($admin)
            ->post(route('articles.improvements.store', $article), [
                'action_taken' => 'Menambahkan meta description 148 karakter yang sesuai search intent',
                'seo_issue_id' => $issue->id,
            ])
            ->assertRedirect(route('articles.show', $article));

        $log = SeoImprovementLog::query()->firstOrFail();
        $this->assertSame(SeoImprovementLog::STATUS_PENDING, $log->outcome_status);
        $this->assertSame(62.0, (float) $log->before_snapshot['seo_score']);

        // Simulate post-fix audit where meta_description_length now passes & score rises to 84.0
        $afterAudit = Audit::factory()->create([
            'company_id' => $company->id,
            'article_id' => $article->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 84.0,
            'coverage_pct' => 100.0,
            'completed_at' => now(),
        ]);

        AuditCheck::factory()->create([
            'audit_id' => $afterAudit->id,
            'category' => CheckCategory::Metadata,
            'check_key' => 'meta_description_length',
            'status' => CheckStatus::Pass,
            'score_awarded' => 10,
            'score_possible' => 10,
            'message' => 'Meta description optimal (148 karakter).',
        ]);

        $validatedLog = app(SeoImprovementTrackingService::class)->validateFix($log, $admin, $afterAudit);

        $this->assertSame(SeoImprovementLog::STATUS_OBSERVED_IMPROVEMENT, $validatedLog->outcome_status);
        $this->assertSame(84.0, (float) $validatedLog->after_snapshot['seo_score']);
        $this->assertSame(IssueStatus::Resolved, $issue->fresh()->status);
    }
}
