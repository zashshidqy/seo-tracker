<?php

namespace Tests\Feature;

use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Audit;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\SeoIssue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ResponsiveMonitoringUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitoring_page_is_restricted_to_master_admin_only(): void
    {
        $masterAdmin = User::factory()->masterAdmin()->create();
        $this->actingAs($masterAdmin)->get(route('monitoring.index'))
            ->assertOk()
            ->assertSee('System Health')
            ->assertSee('Monitoring Koneksi Google Search Console')
            ->assertSee('Status Komponen Sistem')
            ->assertSee('Terakhir diperiksa:');

        foreach ([UserRole::SeoStaff, UserRole::Management] as $role) {
            $customer = User::factory()->create(['role' => $role]);
            $this->actingAs($customer)->get(route('monitoring.index'))->assertForbidden();
        }
    }

    public function test_monitoring_displays_real_google_status_without_exposing_tokens_or_secrets(): void
    {
        config([
            'services.google.client_id' => 'client-id-demo-123',
            'services.google.client_secret' => 'GOCSPX-SUPER-SECRET-VALUE-999',
        ]);

        $admin = User::factory()->masterAdmin()->create();
        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'https://asatechid.com/',
            'encrypted_token' => [
                'access_token' => 'ya29.SECRET-ACCESS-TOKEN-XYZ',
                'refresh_token' => '1//SECRET-REFRESH-TOKEN-ABC',
            ],
            'token_expires_at' => now()->addHour(),
            'connected_at' => now()->subDay(),
            'disconnected_at' => null,
        ]);

        GscSyncRun::factory()->create([
            'connection_id' => $connection->id,
            'property_url' => 'https://asatechid.com/',
            'status' => SyncStatus::Completed,
            'rows_received' => 150,
            'completed_at' => now()->subMinutes(10),
        ]);

        $response = $this->actingAs($admin)->get(route('monitoring.index'));

        $response->assertOk();
        $response->assertSee('Connected');
        $response->assertSee('https://asatechid.com/');
        $response->assertSee('Terautentikasi (OAuth 2.0 Read-Only)');

        // Sensitive credentials/tokens must NEVER appear in rendered HTML.
        $response->assertDontSee('GOCSPX-SUPER-SECRET-VALUE-999');
        $response->assertDontSee('ya29.SECRET-ACCESS-TOKEN-XYZ');
        $response->assertDontSee('1//SECRET-REFRESH-TOKEN-ABC');
    }

    public function test_monitoring_and_dashboard_flag_expired_google_token_requiring_reauth(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'https://asatechid.com/',
            'encrypted_token' => [
                'access_token' => 'ya29.EXPIRED-TOKEN-SECRET',
            ],
            'token_expires_at' => now()->subHours(2),
            'connected_at' => now()->subDays(3),
            'disconnected_at' => null,
        ]);

        GscSyncRun::factory()->create([
            'connection_id' => $connection->id,
            'property_url' => 'https://asatechid.com/',
            'status' => SyncStatus::Failed,
            'error_code' => 'invalid_grant',
            'error_message' => 'OAuth invalid_grant for ya29.EXPIRED-TOKEN-SECRET',
        ]);

        $monitoringResponse = $this->actingAs($admin)->get(route('monitoring.index'));
        $monitoringResponse->assertOk();
        $monitoringResponse->assertSee('Error');
        $monitoringResponse->assertSee('Autentikasi Ulang Diperlukan');
        $monitoringResponse->assertSee('Hubungkan Ulang Google');
        $monitoringResponse->assertDontSee('ya29.EXPIRED-TOKEN-SECRET');

        $dashboardResponse = $this->actingAs($admin)->get(route('dashboard'));
        $dashboardResponse->assertOk();
        $dashboardResponse->assertDontSee('Monitoring Kondisi Sistem');
        $dashboardResponse->assertSee('Koneksi Google Perlu Autentikasi Ulang');
        $dashboardResponse->assertDontSee('ya29.EXPIRED-TOKEN-SECRET');

        $this->actingAs($admin)->get(route('master-admin.system.index'))
            ->assertOk()
            ->assertSee('Kesehatan Sistem');
    }

    public function test_monitoring_reports_real_queue_warning_when_failed_jobs_exist(): void
    {
        $admin = User::factory()->masterAdmin()->create();

        DB::table('failed_jobs')->insert([
            'uuid' => '11111111-2222-3333-4444-555555555555',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\RunArticleAuditJob']),
            'exception' => 'RuntimeException: Test queue failure',
            'failed_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('monitoring.index'));

        $response->assertOk();
        $response->assertSee('Warning');
        $response->assertSee('1 pekerjaan tercatat gagal pada antrean');
    }

    public function test_mobile_nav_and_responsive_cards_render_cleanly_while_respecting_rbac(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $management = User::factory()->create(['role' => UserRole::Management]);

        $article = Article::factory()->create(['created_by' => $admin->id]);
        $audit = Audit::factory()->create([
            'article_id' => $article->id,
            'user_id' => $admin->id,
        ]);
        SeoIssue::factory()->create([
            'audit_id' => $audit->id,
        ]);

        $mgmtDashboard = $this->actingAs($management)->get(route('dashboard'));
        $mgmtDashboard->assertOk();
        $mgmtDashboard->assertSee('nb-mobile-nav', false);
        $mgmtDashboard->assertSee('nbMobileSeoToolsSheet', false);
        $mgmtDashboard->assertSee('nbMobileMoreSheet', false);
        $mgmtDashboard->assertSee('Organic Clicks');
        $mgmtDashboard->assertSee('Site Health');
        $mgmtDashboard->assertDontSee('nb-health-strip', false);
        $mgmtDashboard->assertDontSee('Monitoring Kondisi Sistem');
        $mgmtDashboard->assertDontSee('Google Connection');
        $mgmtDashboard->assertDontSee('User Management');
        $mgmtDashboard->assertDontSee('<span class="nb-sidebar-text">Settings</span>', false);
        $mgmtDashboard->assertDontSee('Status Konfigurasi Sistem');

        // System monitoring belongs strictly in Master Admin System Health (not on /dashboard)
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Monitoring Kondisi Sistem');
        $this->actingAs($admin)->get(route('master-admin.system.index'))
            ->assertOk()
            ->assertSee('Aplikasi &amp; Database', false);

        $this->actingAs($admin)->get(route('articles.index'))
            ->assertOk()
            ->assertSee('nb-mobile-cards', false);

        $this->actingAs($admin)->get(route('seo-issues.index'))
            ->assertOk()
            ->assertSee('nb-mobile-cards', false);

        $this->actingAs($admin)->get(route('audits.index'))
            ->assertOk()
            ->assertSee('nb-mobile-cards', false);

        $this->actingAs($admin)->get(route('users.index'))
            ->assertOk()
            ->assertSee('nb-mobile-cards', false);
    }

    public function test_mobile_header_shows_only_logo_and_bottom_nav_replaces_sidebar_across_pages(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $article = Article::factory()->create(['created_by' => $admin->id]);
        $audit = Audit::factory()->create([
            'article_id' => $article->id,
            'user_id' => $admin->id,
        ]);
        $issue = SeoIssue::factory()->create(['audit_id' => $audit->id]);

        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'https://asatechid.com/',
        ]);
        $syncRun = GscSyncRun::factory()->create([
            'connection_id' => $connection->id,
            'property_url' => 'https://asatechid.com/',
            'status' => SyncStatus::Completed,
            'dimension_schema' => ['page'],
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-28',
        ]);
        GscPerformanceRow::factory()->create([
            'connection_id' => $connection->id,
            'sync_run_id' => $syncRun->id,
            'property_url' => 'https://asatechid.com/',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-28',
            'dimensions' => ['page' => 'https://asatechid.com/artikel-uji/'],
            'clicks' => 25,
            'impressions' => 400,
            'ctr' => 0.0625,
            'position' => 4.5,
        ]);

        // Mobile header strictly renders logo-only brand bar without hamburger or off-canvas sidebar
        $dashboard = $this->actingAs($admin)->get(route('dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('nb-topbar-mobile d-flex d-lg-none', false);
        $dashboard->assertSee('nb-topbar-desktop d-none d-lg-flex', false);
        $dashboard->assertSee('class="nb-sidebar d-none d-lg-flex"', false);
        $dashboard->assertDontSee('id="nbSidebarToggle"', false);
        $dashboard->assertDontSee('id="nbSidebarBackdrop"', false);
        $dashboard->assertSee('nb-sheet-account', false);
        $dashboard->assertSee('Keluar Akun');
        $dashboard->assertSee('seo-ov-kpi-strip', false);
        $dashboard->assertSee('Site Health');

        // GSC Performance (with rows), Sync Runs, Detail pages, AI pages, Operations & Profile render cleanly with page headers and mobile cards
        $gscPerformance = $this->actingAs($admin)->get(route('performance.index', ['preset' => 'page']));
        $gscPerformance->assertOk();
        $gscPerformance->assertSee('nb-page-header', false);
        $gscPerformance->assertSee('nb-preset-tabs-wrap', false);
        $gscPerformance->assertSee('nb-mobile-cards', false);
        $gscPerformance->assertSee('nb-mobile-metric-grid', false);

        foreach ([
            route('google.sync-runs.index'),
            route('articles.show', $article),
            route('audits.show', $audit),
            route('seo-issues.show', $issue),
            route('ai.assistant.index'),
            route('ai.usage.index'),
            route('ai.usage.admin'),
            route('operations.index'),
        ] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertSee('nb-page-header', false)
                ->assertSee('nb-mobile-cards', false);
        }

        foreach ([
            route('profile.show'),
            route('articles.create'),
            route('articles.edit', $article),
            route('users.create'),
            route('users.edit', $admin),
            route('settings.edit'),
            route('google.connection.show'),
            route('reports.index'),
            route('ranking-monitor.index'),
        ] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertSee('nb-page-header', false);
        }
    }
}
