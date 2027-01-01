<?php

namespace Tests\Feature;

use App\Enums\AuditStatus;
use App\Enums\GscConnectionStatus;
use App\Enums\GscDataState;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\SyncStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\SeoIssue;
use App\Models\User;
use App\Models\Website;
use App\Services\Tenancy\TenantContextService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoOverviewDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_disconnected_gsc_renders_honest_empty_states_without_legacy_engine_banners(): void
    {
        $owner = User::factory()->management()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($owner, 'PT Clean Overview');
        $website = Website::query()->create([
            'company_id' => $company->id,
            'created_by' => $owner->id,
            'name' => 'Clean Site',
            'domain' => 'cleansite.example.test',
            'base_url' => 'https://cleansite.example.test',
            'platform' => 'wordpress',
            'is_active' => true,
        ]);

        $article = Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'created_by' => $owner->id,
            'title' => 'Panduan SEO Dasar',
            'normalized_url' => 'https://cleansite.example.test/panduan-seo',
            'is_active' => true,
        ]);

        $audit = Audit::factory()->create([
            'company_id' => $company->id,
            'article_id' => $article->id,
            'user_id' => $owner->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 84.0,
            'completed_at' => now()->subHour(),
        ]);

        SeoIssue::factory()->create([
            'company_id' => $company->id,
            'audit_id' => $audit->id,
            'issue_key' => 'meta_desc_short',
            'title' => 'Meta description terlalu pendek',
            'severity' => IssueSeverity::Critical,
            'status' => IssueStatus::Open,
        ]);

        $response = $this->actingAs($owner)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('Dashboard');
        $response->assertSee('Google Search Console Belum Terhubung');
        $response->assertSee('Site Health');
        $response->assertSee('Cakupan: 1 dari 1 artikel');
        $response->assertSee('Technical Issue');
        $response->assertDontSee('Monitoring Kondisi Sistem');
        $response->assertDontSee('Native SEO Intelligence Engine');
        $response->assertDontSee('Transparansi Penilaian Mandiri');

        $auditRes = $this->actingAs($owner)->get(route('seo-analysis.index'));
        $auditRes->assertOk();
        $auditRes->assertSee('SEO Audit &amp; Health', false);
        $auditRes->assertSee('Cakupan Audit');
        $auditRes->assertSee('Issue per Prioritas');
    }

    public function test_real_gsc_data_populates_kpis_period_filter_opportunities_tables_and_all_tabs(): void
    {
        $owner = User::factory()->management()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($owner, 'PT Data Driven');
        $propertyUrl = 'https://datadriven.example.test/';

        $conn = GscConnection::factory()->create([
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'property_url' => $propertyUrl,
            'connection_status' => GscConnectionStatus::Connected->value,
            'last_synced_at' => now()->subMinutes(10),
        ]);

        $website = Website::query()->create([
            'company_id' => $company->id,
            'created_by' => $owner->id,
            'name' => 'Data Driven',
            'domain' => 'datadriven.example.test',
            'base_url' => 'https://datadriven.example.test',
            'platform' => 'wordpress',
            'is_active' => true,
            'gsc_connection_id' => $conn->id,
            'gsc_property_url' => $propertyUrl,
            'gsc_connection_status' => GscConnectionStatus::Connected->value,
            'gsc_last_synced_at' => now()->subMinutes(10),
        ]);

        $today = CarbonImmutable::now((string) config('app.timezone', 'Asia/Jakarta'))->startOfDay();
        $curStart = $today->subMonthNoOverflow();
        $curEnd = $today;
        $prevEnd = $curStart->subDay();
        $prevStart = $prevEnd->subMonthNoOverflow();

        $dailyRun = GscSyncRun::query()->create([
            'connection_id' => $conn->id,
            'triggered_by' => $owner->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'dimension_preset' => GscDimensionPreset::DailyOverview->value,
            'dimension_schema' => ['date'],
            'data_state' => GscDataState::Final->value,
            'start_date' => $prevStart->toDateString(),
            'end_date' => $curEnd->toDateString(),
            'status' => SyncStatus::Completed->value,
            'finished_at' => now()->subMinutes(10),
        ]);

        // Seed 2 days in current 7d window + 1 earlier day in 1m window + 1 day in previous period
        foreach ([
            [$today->toDateString(), 120, 2000, 7.5],
            [$today->subDays(2)->toDateString(), 80, 1500, 8.5],
            [$today->subDays(15)->toDateString(), 300, 5000, 9.0],
            [$prevEnd->subDays(2)->toDateString(), 250, 6000, 11.0],
        ] as [$dateStr, $clicks, $impr, $pos]) {
            GscPerformanceRow::query()->create([
                'connection_id' => $conn->id,
                'sync_run_id' => $dailyRun->id,
                'property_url' => $propertyUrl,
                'report_type' => GscReportType::Web->value,
                'start_date' => $prevStart->toDateString(),
                'end_date' => $curEnd->toDateString(),
                'dimension_schema' => ['date'],
                'dimensions' => ['date' => $dateStr],
                'clicks' => $clicks,
                'impressions' => $impr,
                'ctr' => round($clicks / $impr, 6),
                'position' => $pos,
            ]);
        }

        // Seed current & previous Page rows + Query rows + Query-Page mapping
        $curPagesRun = GscSyncRun::query()->create([
            'connection_id' => $conn->id,
            'triggered_by' => $owner->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'dimension_preset' => GscDimensionPreset::PagePerformance->value,
            'dimension_schema' => ['page'],
            'data_state' => GscDataState::Final->value,
            'start_date' => $curStart->toDateString(),
            'end_date' => $curEnd->toDateString(),
            'status' => SyncStatus::Completed->value,
            'finished_at' => now()->subMinutes(10),
        ]);

        GscPerformanceRow::query()->create([
            'connection_id' => $conn->id,
            'sync_run_id' => $curPagesRun->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'start_date' => $curStart->toDateString(),
            'end_date' => $curEnd->toDateString(),
            'dimension_schema' => ['page'],
            'dimensions' => ['page' => 'https://datadriven.example.test/low-ctr-guide'],
            'clicks' => 10,
            'impressions' => 1500,
            'ctr' => 0.0067,
            'position' => 9.2,
        ]);

        $curQueriesRun = GscSyncRun::query()->create([
            'connection_id' => $conn->id,
            'triggered_by' => $owner->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'dimension_preset' => GscDimensionPreset::QueryPerformance->value,
            'dimension_schema' => ['query'],
            'data_state' => GscDataState::Final->value,
            'start_date' => $curStart->toDateString(),
            'end_date' => $curEnd->toDateString(),
            'status' => SyncStatus::Completed->value,
            'finished_at' => now()->subMinutes(10),
        ]);

        GscPerformanceRow::query()->create([
            'connection_id' => $conn->id,
            'sync_run_id' => $curQueriesRun->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'start_date' => $curStart->toDateString(),
            'end_date' => $curEnd->toDateString(),
            'dimension_schema' => ['query'],
            'dimensions' => ['query' => 'jasa audit seo b2b'],
            'clicks' => 45,
            'impressions' => 900,
            'ctr' => 0.05,
            'position' => 8.4,
        ]);

        $qpRun = GscSyncRun::query()->create([
            'connection_id' => $conn->id,
            'triggered_by' => $owner->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'dimension_preset' => GscDimensionPreset::QueryPagePerformance->value,
            'dimension_schema' => ['query', 'page'],
            'data_state' => GscDataState::Final->value,
            'start_date' => $curStart->toDateString(),
            'end_date' => $curEnd->toDateString(),
            'status' => SyncStatus::Completed->value,
            'finished_at' => now()->subMinutes(10),
        ]);

        GscPerformanceRow::query()->create([
            'connection_id' => $conn->id,
            'sync_run_id' => $qpRun->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'start_date' => $curStart->toDateString(),
            'end_date' => $curEnd->toDateString(),
            'dimension_schema' => ['query', 'page'],
            'dimensions' => ['query' => 'jasa audit seo b2b', 'page' => 'https://datadriven.example.test/low-ctr-guide'],
            'clicks' => 45,
            'impressions' => 900,
            'ctr' => 0.05,
            'position' => 8.4,
        ]);

        // 1-month dashboard: 120 + 80 + 300 = 500 clicks, +100% vs previous 250 clicks
        $res1m = $this->actingAs($owner)->get(route('dashboard', ['period' => '1m']));
        $res1m->assertOk();
        $res1m->assertSee('500');
        $res1m->assertSee('+100,0% dibanding periode sebelumnya');
        $res1m->assertSee('High Impressions, Low CTR');
        $res1m->assertSee('Near Page One');
        $res1m->assertSee('https://datadriven.example.test/low-ctr-guide');
        $res1m->assertSee('jasa audit seo b2b');
        $res1m->assertSee('Lihat 1 halaman terkait');

        // 7-day period actually recalculates totals (120 + 80 = 200 clicks)
        $res7d = $this->actingAs($owner)->get(route('dashboard', ['period' => '7d']));
        $res7d->assertOk();
        $res7d->assertSee('200');
        $res7d->assertDontSee('+100,0% dibanding periode sebelumnya');

        // Dedicated SEO Audit Hub tabs work cleanly
        $this->actingAs($owner)->get(route('seo-analysis.index', ['tab' => 'site-audit']))
            ->assertOk()
            ->assertSee('Riwayat Site Audit Lengkap');

        $this->actingAs($owner)->get(route('seo-analysis.index', ['tab' => 'pages']))
            ->assertOk()
            ->assertSee('Pages &amp; Content Inventory', false);

        $this->actingAs($owner)->get(route('seo-analysis.index', ['tab' => 'issues']))
            ->assertOk()
            ->assertSee('Open SEO Issues Prioritas');

        // Tenant isolation: another company NEVER sees PT Data Driven's queries or pages on /dashboard
        $otherOwner = User::factory()->management()->create();
        app(TenantContextService::class)->createCompanyForUser($otherOwner, 'PT Isolated Tenant');
        $otherRes = $this->actingAs($otherOwner)->get(route('dashboard'));
        $otherRes->assertOk();
        $otherRes->assertDontSee('jasa audit seo b2b');
        $otherRes->assertDontSee('https://datadriven.example.test/low-ctr-guide');
    }

    public function test_reconnected_gsc_connection_retains_historical_daily_chart_and_comparison_for_same_company_property(): void
    {
        $owner = User::factory()->management()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($owner, 'PT Reconnect History');
        $propertyUrl = 'https://reconnect.example.test/';

        // Older disconnected OAuth connection holds historical daily & previous-period page rows
        $oldConn = GscConnection::factory()->disconnected()->create([
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'property_url' => $propertyUrl,
        ]);

        // Newer active OAuth connection only synced current page rows so far
        $newConn = GscConnection::factory()->create([
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'property_url' => $propertyUrl,
            'connection_status' => GscConnectionStatus::Connected->value,
            'last_synced_at' => now()->subMinutes(5),
        ]);

        Website::query()->create([
            'company_id' => $company->id,
            'created_by' => $owner->id,
            'name' => 'Reconnect Site',
            'domain' => 'reconnect.example.test',
            'base_url' => 'https://reconnect.example.test',
            'platform' => 'wordpress',
            'is_active' => true,
            'gsc_connection_id' => $newConn->id,
            'gsc_property_url' => $propertyUrl,
            'gsc_connection_status' => GscConnectionStatus::Connected->value,
            'gsc_last_synced_at' => now()->subMinutes(5),
        ]);

        $today = CarbonImmutable::now((string) config('app.timezone', 'Asia/Jakarta'))->startOfDay();
        $curStart = $today->subMonthNoOverflow();
        $curEnd = $today;
        $prevEnd = $curStart->subDay();
        $prevStart = $prevEnd->subMonthNoOverflow();

        $oldDailyRun = GscSyncRun::query()->create([
            'connection_id' => $oldConn->id,
            'triggered_by' => $owner->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'dimension_preset' => GscDimensionPreset::DailyOverview->value,
            'dimension_schema' => ['date'],
            'data_state' => GscDataState::Final->value,
            'start_date' => $prevStart->toDateString(),
            'end_date' => $curStart->addDays(5)->toDateString(),
            'status' => SyncStatus::Completed->value,
            'finished_at' => now()->subDays(5),
        ]);

        GscPerformanceRow::query()->create([
            'connection_id' => $oldConn->id,
            'sync_run_id' => $oldDailyRun->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'start_date' => $prevStart->toDateString(),
            'end_date' => $curStart->addDays(5)->toDateString(),
            'dimension_schema' => ['date'],
            'dimensions' => ['date' => $curStart->addDays(2)->toDateString()],
            'clicks' => 12,
            'impressions' => 400,
            'ctr' => 0.03,
            'position' => 10.0,
        ]);

        $oldPagesRun = GscSyncRun::query()->create([
            'connection_id' => $oldConn->id,
            'triggered_by' => $owner->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'dimension_preset' => GscDimensionPreset::PagePerformance->value,
            'dimension_schema' => ['page'],
            'data_state' => GscDataState::Final->value,
            'start_date' => $prevStart->toDateString(),
            'end_date' => $prevEnd->toDateString(),
            'status' => SyncStatus::Completed->value,
            'finished_at' => now()->subDays(20),
        ]);

        GscPerformanceRow::query()->create([
            'connection_id' => $oldConn->id,
            'sync_run_id' => $oldPagesRun->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'start_date' => $prevStart->toDateString(),
            'end_date' => $prevEnd->toDateString(),
            'dimension_schema' => ['page'],
            'dimensions' => ['page' => 'https://reconnect.example.test/'],
            'clicks' => 50,
            'impressions' => 1000,
            'ctr' => 0.05,
            'position' => 12.0,
        ]);

        $newPagesRun = GscSyncRun::query()->create([
            'connection_id' => $newConn->id,
            'triggered_by' => $owner->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'dimension_preset' => GscDimensionPreset::PagePerformance->value,
            'dimension_schema' => ['page'],
            'data_state' => GscDataState::Final->value,
            'start_date' => $curStart->toDateString(),
            'end_date' => $curEnd->toDateString(),
            'status' => SyncStatus::Completed->value,
            'finished_at' => now()->subMinutes(5),
        ]);

        GscPerformanceRow::query()->create([
            'connection_id' => $newConn->id,
            'sync_run_id' => $newPagesRun->id,
            'property_url' => $propertyUrl,
            'report_type' => GscReportType::Web->value,
            'start_date' => $curStart->toDateString(),
            'end_date' => $curEnd->toDateString(),
            'dimension_schema' => ['page'],
            'dimensions' => ['page' => 'https://reconnect.example.test/'],
            'clicks' => 75,
            'impressions' => 1500,
            'ctr' => 0.05,
            'position' => 10.0,
        ]);

        $response = $this->actingAs($owner)->get(route('dashboard', ['period' => '1m']));
        $response->assertOk();
        $response->assertSee('75');
        $response->assertSee('+50,0% dibanding periode sebelumnya');
        $response->assertSee('Membaik 2,0 posisi');
        $response->assertSee('data-seo-overview-chart=', false);
    }
}
