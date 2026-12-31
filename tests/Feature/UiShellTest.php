<?php

namespace Tests\Feature;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class UiShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_reusable_blade_components_render_with_expected_structure_and_aria(): void
    {
        $this->withViewErrors(['url' => 'URL wajib berada pada domain allowlist.']);

        $rendered = Blade::render(<<<'BLADE'
            <x-nb.card title="Judul Kartu" :accent="true">
                <x-nb.metric-card label="Clicks" value="120" icon="bi-cursor-fill" source="GSC API" />
                <x-nb.badge variant="pass">Pass</x-nb.badge>
                <x-nb.badge variant="warning">Warning</x-nb.badge>
                <x-nb.badge variant="fail">Fail</x-nb.badge>
                <x-nb.alert variant="warning" title="Peringatan">Isi peringatan</x-nb.alert>
                <x-nb.button variant="primary" icon="bi-plus-lg">Tambah</x-nb.button>
                <x-nb.input name="url" label="URL Artikel" helper="Gunakan HTTPS" :required="true" />
                <x-nb.select name="role" label="Role" :options="['admin' => 'Administrator']" selected="admin" />
                <x-nb.textarea name="note" label="Catatan" />
                <x-nb.modal id="confirmArchive" title="Konfirmasi Arsip" variant="danger">Yakin?</x-nb.modal>
                <x-nb.table caption="Daftar uji">
                    <x-slot:head><tr><th>Kolom</th></tr></x-slot:head>
                    <tr><td>Nilai</td></tr>
                </x-nb.table>
            </x-nb.card>
        BLADE);

        $this->assertStringContainsString('nb-card-header-accent', $rendered);
        $this->assertStringContainsString('nb-metric-card', $rendered);
        $this->assertStringContainsString('nb-badge-pass', $rendered);
        $this->assertStringContainsString('bi-check-circle-fill', $rendered);
        $this->assertStringContainsString('role="alert"', $rendered);
        $this->assertStringContainsString('aria-invalid="true"', $rendered);
        $this->assertStringContainsString('URL wajib berada pada domain allowlist.', $rendered);
        $this->assertStringContainsString('id="confirmArchive"', $rendered);
        $this->assertStringContainsString('nb-table', $rendered);
    }

    public function test_state_component_renders_all_required_ui_states(): void
    {
        $rendered = Blade::render(<<<'BLADE'
            <x-nb.state variant="empty" title="Kosong" description="Belum ada baris." />
            <x-nb.state variant="loading" title="Memuat" />
            <x-nb.state variant="error" title="Gagal" description="Koneksi terputus." />
            <x-nb.state variant="partial" title="Parsial" description="Coverage di bawah 80%." />
            <x-nb.state variant="unauthorized" title="Ditolak" description="Khusus Admin." />
        BLADE);

        $this->assertStringContainsString('nb-skeleton-line', $rendered);
        $this->assertStringContainsString('nb-state-panel-error', $rendered);
        $this->assertStringContainsString('nb-state-panel-partial', $rendered);
        $this->assertStringContainsString('nb-state-panel-unauthorized', $rendered);
        $this->assertStringContainsString('Coverage di bawah 80%.', $rendered);
    }

    public function test_dashboard_displays_real_audit_and_gsc_summaries_without_leaking_tokens(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $article = Article::factory()->create([
            'created_by' => $admin->id,
            'title' => 'Panduan Technical SEO WordPress',
        ]);
        $audit = Audit::factory()->partial()->create([
            'article_id' => $article->id,
            'user_id' => $admin->id,
            'seo_score' => 76.5,
            'coverage_pct' => 72.0,
        ]);
        SeoIssue::factory()->create([
            'audit_id' => $audit->id,
            'severity' => IssueSeverity::Critical,
            'status' => IssueStatus::Open,
        ]);

        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'sc-domain:demo.example.test',
            'encrypted_token' => [
                'access_token' => 'never-render-this-token-in-html',
                'refresh_token' => 'never-render-this-refresh-token',
            ],
        ]);
        $syncRun = GscSyncRun::factory()->create([
            'connection_id' => $connection->id,
            'property_url' => 'sc-domain:demo.example.test',
            'status' => SyncStatus::Completed,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-28',
        ]);

        // Row 1: 90 clicks / 1000 impressions (9% CTR, pos 2.0)
        // Row 2: 10 clicks / 1000 impressions (1% CTR, pos 10.0)
        // Aggregate CTR = 100 / 2000 = 5.00%, weighted position = (2000 + 10000) / 2000 = 6.00
        GscPerformanceRow::factory()->create([
            'connection_id' => $connection->id,
            'sync_run_id' => $syncRun->id,
            'property_url' => 'sc-domain:demo.example.test',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-28',
            'dimensions' => ['page' => 'https://demo.example.test/articles/a'],
            'clicks' => 90,
            'impressions' => 1000,
            'ctr' => 0.09,
            'position' => 2.0,
        ]);
        GscPerformanceRow::factory()->create([
            'connection_id' => $connection->id,
            'sync_run_id' => $syncRun->id,
            'property_url' => 'sc-domain:demo.example.test',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-28',
            'dimensions' => ['page' => 'https://demo.example.test/articles/b'],
            'clicks' => 10,
            'impressions' => 1000,
            'ctr' => 0.01,
            'position' => 10.0,
        ]);

        $response = $this->actingAs($admin)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('GSC: Terhubung');
        $response->assertSee('sc-domain:demo.example.test');
        $response->assertSee('100');
        $response->assertSee('2,000');
        $response->assertSee('5.00%');
        $response->assertSee('6.00');
        $response->assertSee('Panduan Technical SEO WordPress');
        $response->assertSee('Provisional');
        $response->assertSee('72%');
        $response->assertDontSee('never-render-this-token-in-html');
        $response->assertDontSee('never-render-this-refresh-token');
    }

    public function test_dashboard_distinguishes_gsc_sync_failure_from_zero_metrics(): void
    {
        $staff = User::factory()->seoStaff()->create();
        $connection = GscConnection::factory()->create([
            'user_id' => $staff->id,
            'property_url' => 'sc-domain:demo.example.test',
        ]);
        GscSyncRun::factory()->create([
            'connection_id' => $connection->id,
            'status' => SyncStatus::Failed,
            'error_code' => 'GSC_PERMISSION_DENIED',
            'error_message' => 'Akses properti GSC ditolak oleh Google API.',
        ]);

        $response = $this->actingAs($staff)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Sync Gagal');
        $response->assertSee('Akses properti GSC ditolak oleh Google API.');
    }

    public function test_sidebar_hides_admin_navigation_for_non_admin_roles(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $management = User::factory()->management()->create();

        $adminResponse = $this->actingAs($admin)->get(route('dashboard'));
        $adminResponse->assertOk();
        $adminResponse->assertSee('Google Connection');
        $adminResponse->assertSee('User Management');
        $adminResponse->assertSee('Settings');

        $mgmtResponse = $this->actingAs($management)->get(route('dashboard'));
        $mgmtResponse->assertOk();
        $mgmtResponse->assertDontSee('Google Connection');
        $mgmtResponse->assertDontSee('User Management');
        $mgmtResponse->assertDontSee('<span class="nb-sidebar-text">Settings</span>', false);
    }

    public function test_sidebar_and_login_display_official_brand_logo_instead_of_st_placeholder(): void
    {
        $this->assertFileExists(public_path('images/branding/logo-mark.jpg'));

        $loginResponse = $this->get(route('login'));
        $loginResponse->assertOk();
        $loginResponse->assertSee('images/branding/logo-mark.jpg');
        $loginResponse->assertSee('alt="Logo SEO TRACKER"', false);
        $loginResponse->assertSee('SEO TRACKER');
        $loginResponse->assertDontSee('>ST<', false);

        $admin = User::factory()->masterAdmin()->create();
        $dashboardResponse = $this->actingAs($admin)->get(route('dashboard'));
        $dashboardResponse->assertOk();
        $dashboardResponse->assertSee('id="nbSidebarScroll"', false);
        $dashboardResponse->assertSee('data-sidebar-scroll', false);
        $dashboardResponse->assertSee('images/branding/logo-mark.jpg');
        $dashboardResponse->assertSee('alt="Logo SEO TRACKER"', false);
        $dashboardResponse->assertSee('SEO TRACKER');
        $dashboardResponse->assertDontSee('>ST<', false);
    }

    public function test_not_found_page_renders_neobrutalism_error_template(): void
    {
        $response = $this->get('/halaman-yang-tidak-ada-404');

        $response->assertNotFound();
        $response->assertSee('404 — Halaman Tidak Ditemukan');
    }

    public function test_sidebar_activates_exactly_one_menu_item_per_route_including_audit_history(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $article = Article::factory()->create();
        $audit = Audit::factory()->create(['article_id' => $article->id]);
        $issue = SeoIssue::factory()->create(['audit_id' => $audit->id]);

        $routeExpectations = [
            route('dashboard') => 'Dashboard',
            route('articles.index') => 'Pages &amp; Content',
            route('articles.create') => 'Pages &amp; Content',
            route('articles.show', $article) => 'Pages &amp; Content',
            route('articles.edit', $article) => 'Pages &amp; Content',
            route('audits.index') => 'Site Audit',
            route('audits.show', $audit) => 'Site Audit',
            route('audits.compare') => 'Site Audit',
            route('seo-issues.index') => 'SEO Issues',
            route('seo-issues.show', $issue) => 'SEO Issues',
            route('ai.assistant.index') => 'AI SEO Assistant',
            route('ai.usage.index') => 'AI Usage &amp; Credits',
            route('performance.index') => 'Search Performance',
            route('google.sync-runs.index') => 'Search Performance',
            route('ranking-monitor.index') => 'Rank Tracking',
            route('reports.index') => 'Reports',
            route('google.connection.show') => 'Google Connection',
            route('settings.edit') => 'Settings',
            route('users.index') => 'User Management',
            route('users.create') => 'User Management',
            route('operations.index') => 'Operations',
            route('admin.data-management.index') => 'Data Management',
            route('ai.usage.admin') => 'AI Admin &amp; Quotas',
            route('profile.show') => 'Profile',
        ];

        foreach ($routeExpectations as $url => $expectedLabel) {
            $response = $this->actingAs($admin)->get($url);
            $response->assertOk();

            $html = (string) $response->getContent();

            $this->assertSame(
                1,
                substr_count($html, 'aria-current="page"'),
                "Expected exactly 1 active sidebar item on {$url} ({$expectedLabel})."
            );

            $this->assertSame(
                1,
                substr_count($html, 'class="nb-nav-link is-active"'),
                "Expected exactly 1 .nb-nav-link.is-active on {$url} ({$expectedLabel})."
            );

            $this->assertSame(
                1,
                substr_count($html, 'nb-sidebar-badge'),
                "Expected exactly 1 sidebar badge (BETA on Ranking Monitor) on {$url}."
            );
            $this->assertStringNotContainsString('SERP Ranking', $html);
            $this->assertStringNotContainsString('Keyword Monitor', $html);
            $this->assertStringNotContainsString('Article Performance', $html);

            $this->assertMatchesRegularExpression(
                '/class="nb-nav-link is-active"[\s\S]*?<span class="nb-sidebar-text">'.preg_quote($expectedLabel, '/').'<\/span>/m',
                $html,
                "Expected active sidebar link to match {$expectedLabel} on {$url}."
            );
        }
    }
}
