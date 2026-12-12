<?php

namespace Tests\Feature;

use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Jobs\SyncKeywordMonitorJob;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\KeywordDailyMetric;
use App\Models\KeywordPageMetric;
use App\Models\KeywordSyncHistory;
use App\Models\User;
use App\Services\KeywordMonitor\KeywordMonitorSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class KeywordMonitorTest extends TestCase
{
    use RefreshDatabase;

    private function createConnectedGsc(User $admin, string $propertyUrl = 'https://blog.example.test/'): GscConnection
    {
        return GscConnection::query()->create([
            'user_id' => $admin->id,
            'property_url' => $propertyUrl,
            'encrypted_token' => [
                'access_token' => 'fake-access-token',
                'refresh_token' => 'fake-refresh-token',
                'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
            ],
            'token_expires_at' => now()->addHour(),
            'connected_at' => now(),
            'disconnected_at' => null,
        ]);
    }

    public function test_sync_ingests_multi_article_keywords_idempotently_and_preserves_old_data_on_failure(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $connection = $this->createConnectedGsc($admin);

        $articleA = Article::factory()->create([
            'created_by' => $admin->id,
            'title' => 'Panduan Jasa Pasang CCTV',
            'url' => 'https://blog.example.test/jasa-pasang-cctv/',
            'normalized_url' => 'https://blog.example.test/jasa-pasang-cctv',
        ]);
        $articleB = Article::factory()->create([
            'created_by' => $admin->id,
            'title' => 'Harga Paket CCTV Pabrik',
            'url' => 'https://blog.example.test/paket-cctv-pabrik/',
            'normalized_url' => 'https://blog.example.test/paket-cctv-pabrik',
        ]);

        // Mock GSC Search Analytics API (`query`, `page`, `date`)
        // Includes: 1 keyword -> 2 articles, multiple keywords -> 1 article, untitled URL, and >30 position
        $gscPayload = [
            'rows' => [
                // Previous period (2026-12-01): position 8.0
                ['keys' => ['jasa pasang cctv', 'https://blog.example.test/jasa-pasang-cctv/', '2026-12-01'], 'clicks' => 5, 'impressions' => 100, 'ctr' => 0.05, 'position' => 8.0],
                // Current period (2026-12-09): same keyword appears on TWO articles!
                ['keys' => ['jasa pasang cctv', 'https://blog.example.test/jasa-pasang-cctv/', '2026-12-09'], 'clicks' => 12, 'impressions' => 200, 'ctr' => 0.06, 'position' => 4.2],
                ['keys' => ['jasa pasang cctv', 'https://blog.example.test/paket-cctv-pabrik/', '2026-12-09'], 'clicks' => 3, 'impressions' => 50, 'ctr' => 0.06, 'position' => 9.0],
                // Second keyword on the same article A (Page 2)
                ['keys' => ['vendor cctv terpercaya', 'https://blog.example.test/jasa-pasang-cctv/', '2026-12-09'], 'clicks' => 2, 'impressions' => 80, 'ctr' => 0.025, 'position' => 12.6],
                // URL not registered in local articles table (no page_title, Page 3)
                ['keys' => ['service kamera pengawas', 'https://blog.example.test/halaman-tanpa-judul/', '2026-12-09'], 'clicks' => 1, 'impressions' => 40, 'ctr' => 0.025, 'position' => 23.4],
                // Position > 30 (must be retained as 30+, never dropped)
                ['keys' => ['sistem keamanan jauh', 'https://blog.example.test/paket-cctv-pabrik/', '2026-12-09'], 'clicks' => 0, 'impressions' => 15, 'ctr' => 0.0, 'position' => 38.5],
            ],
        ];

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::sequence()
                ->push($gscPayload, 200)
                ->push($gscPayload, 200) // Re-sync idempotency test
                ->push(['error' => ['message' => 'Permission denied']], 403), // Failure test
        ]);

        $syncService = app(KeywordMonitorSyncService::class);

        // 1. First sync succeeds
        $first = $syncService->requestSync($connection, 'manual', '2026-12-01', '2026-12-10', $admin, runSync: true);
        $this->assertFalse($first['already_running']);
        $this->assertSame(SyncStatus::Completed, $first['sync']->status);
        $this->assertSame(4, $first['sync']->keywords_processed);
        $this->assertSame(3, $first['sync']->pages_processed);
        $this->assertSame('2026-12-09', $first['sync']->latest_data_date?->toDateString()); // Does NOT fabricate 2026-12-10!

        $dailyCountAfterFirst = KeywordDailyMetric::count();
        $pageCountAfterFirst = KeywordPageMetric::count();
        $this->assertSame(5, $dailyCountAfterFirst); // 4 queries on 12-09 + 1 query on 12-01
        $this->assertSame(6, $pageCountAfterFirst);

        // Verify matched local article titles & null title fallback
        $matchedPageRow = KeywordPageMetric::where('article_id', $articleA->id)->firstOrFail();
        $this->assertSame('Panduan Jasa Pasang CCTV', $matchedPageRow->page_title);

        $unmatchedPageRow = KeywordPageMetric::where('page_url', 'https://blog.example.test/halaman-tanpa-judul/')->firstOrFail();
        $this->assertNull($unmatchedPageRow->article_id);
        $this->assertNull($unmatchedPageRow->page_title);

        // 2. Re-sync with identical data is 100% idempotent (zero duplicates)
        $second = $syncService->requestSync($connection, 'manual', '2026-12-01', '2026-12-10', $admin, runSync: true);
        $this->assertSame(SyncStatus::Completed, $second['sync']->status);
        $this->assertSame($dailyCountAfterFirst, KeywordDailyMetric::count());
        $this->assertSame($pageCountAfterFirst, KeywordPageMetric::count());

        // 3. Failing sync records safe error AND preserves ALL previous metrics
        $third = $syncService->requestSync($connection, 'manual', '2026-12-01', '2026-12-10', $admin, runSync: true);
        $this->assertSame(SyncStatus::Failed, $third['sync']->status);
        $this->assertSame('GSC_PERMISSION_DENIED', $third['sync']->error_code);
        $this->assertSame($dailyCountAfterFirst, KeywordDailyMetric::count());
        $this->assertSame($pageCountAfterFirst, KeywordPageMetric::count());
    }

    public function test_manual_and_automatic_sync_prevent_duplicate_concurrent_runs_and_respect_rbac(): void
    {
        Queue::fake();

        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $management = User::factory()->create(['role' => UserRole::Management, 'is_active' => true]);

        // Disconnected GSC -> error redirect with clear message
        $this->actingAs($admin)
            ->post(route('keywords.sync'))
            ->assertRedirect(route('keywords.index'))
            ->assertSessionHas('error');

        $connection = $this->createConnectedGsc($admin);

        // Management cannot trigger sync (403)
        $this->actingAs($management)
            ->post(route('keywords.sync'))
            ->assertForbidden();

        // SEO Staff triggers manual sync -> queued job dispatched once
        $this->actingAs($staff)
            ->post(route('keywords.sync'))
            ->assertRedirect(route('keywords.index'))
            ->assertSessionHas('status');

        Queue::assertPushed(SyncKeywordMonitorJob::class, 1);
        $this->assertSame(1, KeywordSyncHistory::count());
        $firstSync = KeywordSyncHistory::firstOrFail();
        $this->assertSame('manual', $firstSync->sync_type);
        $this->assertSame(SyncStatus::Queued, $firstSync->status);

        // Second manual click while queued -> prevented (no duplicate job/history)
        $this->actingAs($admin)
            ->post(route('keywords.sync'))
            ->assertRedirect(route('keywords.index'));

        Queue::assertPushed(SyncKeywordMonitorJob::class, 1);
        $this->assertSame(1, KeywordSyncHistory::count());

        // Automatic scheduler command while queued -> also skipped (no duplicate)
        Artisan::call('app:dispatch-keyword-monitor-sync');
        Queue::assertPushed(SyncKeywordMonitorJob::class, 1);

        // Polling status JSON endpoint works
        $this->actingAs($management)
            ->getJson(route('keywords.sync.status', $firstSync))
            ->assertOk()
            ->assertJson([
                'id' => $firstSync->id,
                'status' => 'queued',
                'label' => 'Menunggu',
                'is_terminal' => false,
            ]);

        // Mark first sync completed, then automatic command dispatches automatic sync
        $firstSync->update(['status' => SyncStatus::Completed, 'finished_at' => now()]);

        Artisan::call('app:dispatch-keyword-monitor-sync');
        Queue::assertPushed(SyncKeywordMonitorJob::class, 2);
        $autoSync = KeywordSyncHistory::latest('id')->firstOrFail();
        $this->assertSame('automatic', $autoSync->sync_type);
    }

    public function test_ui_sidebar_beta_badge_filters_pagination_and_keyword_detail_work(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $connection = $this->createConnectedGsc($admin);
        $propertyHash = GscPerformanceRow::hashProperty((string) $connection->property_url);

        // Seed 22 unique keywords across Page 1, 2, 3, and 30+ to verify stats, filters, sorting, and pagination
        $today = '2026-12-10';
        $prevDay = '2026-12-03';

        $article1 = Article::factory()->create([
            'created_by' => $admin->id,
            'title' => 'Artikel Utama CCTV',
            'url' => 'https://blog.example.test/cctv-utama/',
            'normalized_url' => 'https://blog.example.test/cctv-utama',
        ]);
        $article2 = Article::factory()->create([
            'created_by' => $admin->id,
            'title' => 'Artikel Kedua CCTV',
            'url' => 'https://blog.example.test/cctv-kedua/',
            'normalized_url' => 'https://blog.example.test/cctv-kedua',
        ]);

        // Keyword #1 (Page 1, improved from 8.0 -> 3.4, TWO articles!)
        $q1 = 'jasa pasang cctv kantor';
        $q1Hash = KeywordDailyMetric::hashQuery($q1);
        KeywordDailyMetric::create([
            'connection_id' => $connection->id, 'property_hash' => $propertyHash,
            'query' => $q1, 'query_hash' => $q1Hash, 'data_date' => $prevDay,
            'clicks' => 5, 'impressions' => 100, 'ctr' => 0.05, 'avg_position' => 8.0,
        ]);
        KeywordDailyMetric::create([
            'connection_id' => $connection->id, 'property_hash' => $propertyHash,
            'query' => $q1, 'query_hash' => $q1Hash, 'data_date' => $today,
            'clicks' => 25, 'impressions' => 400, 'ctr' => 0.0625, 'avg_position' => 3.4,
        ]);
        KeywordPageMetric::create([
            'connection_id' => $connection->id, 'property_hash' => $propertyHash,
            'query' => $q1, 'query_hash' => $q1Hash,
            'page_url' => $article1->url, 'page_url_hash' => $article1->normalized_url_hash,
            'article_id' => $article1->id, 'page_title' => $article1->title,
            'data_date' => $today, 'clicks' => 20, 'impressions' => 300, 'ctr' => 0.066, 'avg_position' => 3.0,
        ]);
        KeywordPageMetric::create([
            'connection_id' => $connection->id, 'property_hash' => $propertyHash,
            'query' => $q1, 'query_hash' => $q1Hash,
            'page_url' => $article2->url, 'page_url_hash' => $article2->normalized_url_hash,
            'article_id' => $article2->id, 'page_title' => $article2->title,
            'data_date' => $today, 'clicks' => 5, 'impressions' => 100, 'ctr' => 0.05, 'avg_position' => 4.6,
        ]);

        // Seed 21 more keywords (Page 2, Page 3, 30+) to test pagination (>20 per page)
        for ($i = 2; $i <= 22; $i++) {
            $q = "keyword uji nomor {$i}";
            $pos = match (true) {
                $i <= 10 => 14.0,  // Page 2
                $i <= 16 => 25.0,  // Page 3
                default => 42.5,   // 30+
            };
            KeywordDailyMetric::create([
                'connection_id' => $connection->id, 'property_hash' => $propertyHash,
                'query' => $q, 'query_hash' => KeywordDailyMetric::hashQuery($q), 'data_date' => $today,
                'clicks' => 1, 'impressions' => 50 - $i, 'ctr' => 0.02, 'avg_position' => $pos,
            ]);
        }

        // Index page: sidebar active ONLY on Keyword Monitor, BETA badge visible, pagination present
        $response = $this->actingAs($admin)->get(route('keywords.index'));
        $response->assertOk()
            ->assertSee('Keyword Monitor')
            ->assertSee('BETA')
            ->assertSee('Update Sekarang')
            ->assertSee($q1)
            ->assertSee('#3')
            ->assertSee('Halaman 1')
            ->assertSee('+1 artikel lainnya')
            ->assertSee('Naik 4.6')
            ->assertSee('page=2');

        // Verify exactly ONE sidebar item is active (`nb-nav-link is-active`)
        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'nb-nav-link is-active'));

        // Page 30+ filter works
        $this->actingAs($admin)
            ->get(route('keywords.index', ['page_filter' => 'page_30_plus']))
            ->assertOk()
            ->assertSee('keyword uji nomor 22')
            ->assertDontSee($q1);

        // Search filter works
        $this->actingAs($admin)
            ->get(route('keywords.index', ['q' => 'pasang cctv']))
            ->assertOk()
            ->assertSee($q1)
            ->assertDontSee('keyword uji nomor 22');

        // Detail page displays BOTH articles & daily trend & sidebar stays active on Keyword Monitor
        $detailResp = $this->actingAs($admin)->get(route('keywords.show', $q1Hash));
        $detailResp->assertOk()
            ->assertSee($q1)
            ->assertSee('Artikel Utama CCTV')
            ->assertSee('Artikel Kedua CCTV')
            ->assertSee('Tren Posisi Harian')
            ->assertSee('Naik 4.6');
        $this->assertSame(1, substr_count($detailResp->getContent(), 'nb-nav-link is-active'));
    }

    public function test_empty_state_when_gsc_disconnected_and_error_state_when_sync_failed(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

        // Disconnected empty state
        $this->actingAs($admin)
            ->get(route('keywords.index'))
            ->assertOk()
            ->assertSee('Google Search Console Belum Terhubung')
            ->assertSee('Hubungkan Google Search Console');

        // Connected with failed latest sync -> error alert rendered cleanly
        $connection = $this->createConnectedGsc($admin);
        KeywordSyncHistory::create([
            'connection_id' => $connection->id,
            'property_url' => (string) $connection->property_url,
            'sync_type' => 'manual',
            'status' => SyncStatus::Failed,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
            'error_code' => 'GSC_RATE_LIMITED',
            'error_message' => 'Batas kuota permintaan Google Search Console API tercapai (HTTP 429).',
            'finished_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('keywords.index'))
            ->assertOk()
            ->assertSee('Sinkronisasi Terbaru Gagal')
            ->assertSee('HTTP 429')
            ->assertSee('Belum Ada Data Keyword Monitor');
    }
}
