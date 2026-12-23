<?php

namespace Tests\Feature;

use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Audit;
use App\Models\GscConnection;
use App\Models\GscSyncRun;
use App\Models\SeoIssue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ResponsiveMonitoringUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitoring_page_is_accessible_by_all_authenticated_roles(): void
    {
        foreach ([UserRole::Admin, UserRole::SeoStaff, UserRole::Management] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $response = $this->actingAs($user)->get(route('monitoring.index'));

            $response->assertOk();
            $response->assertSee('System Health');
            $response->assertSee('Monitoring Koneksi Google Search Console');
            $response->assertSee('Status Komponen Sistem');
            $response->assertSee('Terakhir diperiksa:');
        }
    }

    public function test_monitoring_displays_real_google_status_without_exposing_tokens_or_secrets(): void
    {
        config([
            'services.google.client_id' => 'client-id-demo-123',
            'services.google.client_secret' => 'GOCSPX-SUPER-SECRET-VALUE-999',
        ]);

        $admin = User::factory()->create(['role' => UserRole::Admin]);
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
        $admin = User::factory()->create(['role' => UserRole::Admin]);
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
        $dashboardResponse->assertSee('Monitoring Kondisi Sistem');
        $dashboardResponse->assertSee('Koneksi Google Perlu Autentikasi Ulang');
        $dashboardResponse->assertDontSee('ya29.EXPIRED-TOKEN-SECRET');
    }

    public function test_monitoring_reports_real_queue_warning_when_failed_jobs_exist(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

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
        $admin = User::factory()->create(['role' => UserRole::Admin]);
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
        $mgmtDashboard->assertSee('nb-health-strip', false);
        $mgmtDashboard->assertDontSee('Google Connection');
        $mgmtDashboard->assertDontSee('User Management');
        $mgmtDashboard->assertDontSee('Settings');
        $mgmtDashboard->assertDontSee('Status Konfigurasi Sistem');
        $mgmtDashboard->assertSee('Ringkasan Ranking &amp; Aksi Cepat', false);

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
}
