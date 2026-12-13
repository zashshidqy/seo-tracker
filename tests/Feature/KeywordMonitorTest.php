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
use App\Services\KeywordMonitor\KeywordMonitorQueryService;
use App\Services\KeywordMonitor\KeywordMonitorSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class KeywordMonitorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'seo.features.keyword_monitor' => true,
            'seo.features.article_performance' => true,
        ]);
    }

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

    public function test_sync_separates_website_level_and_page_level_positions_idempotently_and_preserves_data_on_failure(): void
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

        // True property-level [`query`, `date`] rows:
        // Notice `asatech` has 11 property impressions at avg_position 1.3636, whereas page-level splits across 2 URLs (13 imp, 2.31)!
        $keywordLevelRows = [
            'rows' => [
                ['keys' => ['asatech', '2026-12-01'], 'clicks' => 2, 'impressions' => 10, 'ctr' => 0.2, 'position' => 4.0],
                ['keys' => ['asatech', '2026-12-09'], 'clicks' => 5, 'impressions' => 11, 'ctr' => 0.4545, 'position' => 1.3636],
                ['keys' => ['vendor cctv terpercaya', '2026-12-09'], 'clicks' => 2, 'impressions' => 80, 'ctr' => 0.025, 'position' => 10.4],
                ['keys' => ['service kamera pengawas', '2026-12-09'], 'clicks' => 1, 'impressions' => 40, 'ctr' => 0.025, 'position' => 25.2],
                ['keys' => ['sistem keamanan jauh', '2026-12-09'], 'clicks' => 0, 'impressions' => 15, 'ctr' => 0.0, 'position' => 35.8],
                ['keys' => ['keyword tanpa posisi', '2026-12-09'], 'clicks' => 0, 'impressions' => 5, 'ctr' => 0.0, 'position' => null],
            ],
        ];

        // Separate page-level [`query`, `page`, `date`] rows (with distinct URLs & untitled URL)
        $pageLevelRows = [
            'rows' => [
                ['keys' => ['asatech', 'https://blog.example.test/jasa-pasang-cctv/', '2026-12-09'], 'clicks' => 4, 'impressions' => 10, 'ctr' => 0.4, 'position' => 1.4],
                ['keys' => ['asatech', 'https://blog.example.test/paket-cctv-pabrik/', '2026-12-09'], 'clicks' => 1, 'impressions' => 3, 'ctr' => 0.3333, 'position' => 5.3333],
                ['keys' => ['vendor cctv terpercaya', 'https://blog.example.test/jasa-pasang-cctv/', '2026-12-09'], 'clicks' => 2, 'impressions' => 80, 'ctr' => 0.025, 'position' => 10.4],
                ['keys' => ['service kamera pengawas', 'https://blog.example.test/halaman-tanpa-judul/', '2026-12-09'], 'clicks' => 1, 'impressions' => 40, 'ctr' => 0.025, 'position' => 25.2],
                // Distinct URL with similar slug must NEVER be collapsed into jasa-pasang-cctv
                ['keys' => ['service kamera pengawas', 'https://blog.example.test/halaman-tanpa-judul-2/', '2026-12-09'], 'clicks' => 0, 'impressions' => 10, 'ctr' => 0.0, 'position' => 29.0],
                ['keys' => ['sistem keamanan jauh', 'https://blog.example.test/paket-cctv-pabrik/', '2026-12-09'], 'clicks' => 0, 'impressions' => 15, 'ctr' => 0.0, 'position' => 35.8],
            ],
        ];

        $failNext = false;
        Http::fake(function (Request $request) use ($keywordLevelRows, $pageLevelRows, &$failNext) {
            if ($failNext) {
                return Http::response(['error' => ['message' => 'Permission denied']], 403);
            }

            $dimensions = $request->data()['dimensions'] ?? [];
            if ($dimensions === ['query', 'date']) {
                return Http::response($keywordLevelRows, 200);
            }

            if ($dimensions === ['query', 'page', 'date']) {
                return Http::response($pageLevelRows, 200);
            }

            return Http::response(['rows' => []], 200);
        });

        $syncService = app(KeywordMonitorSyncService::class);

        // 1. First sync succeeds and keeps website-level vs page-level strictly separated
        $first = $syncService->requestSync($connection, 'manual', '2026-12-01', '2026-12-10', $admin, runSync: true);
        $sync1 = $first['sync'];
        $this->assertSame(SyncStatus::Completed, $sync1->status);
        $this->assertSame(2, $sync1->requests_count);
        $this->assertSame(12, $sync1->rows_received);
        $this->assertSame(12, $sync1->rows_saved);
        $this->assertSame(0, $sync1->rows_updated);
        $this->assertTrue($sync1->fetch_completed);
        $this->assertSame('2026-12-09', $sync1->latest_data_date?->toDateString());

        // Website-level `asatech` MUST remain 11 impressions & position 1.3636 (NOT 13 / 2.31 from page sum!)
        $asatechDaily = KeywordDailyMetric::where('query', 'asatech')
            ->whereDate('data_date', '2026-12-09')
            ->firstOrFail();
        $this->assertSame(11, $asatechDaily->impressions);
        $this->assertSame(5, $asatechDaily->clicks);
        $this->assertEqualsWithDelta(1.3636, (float) $asatechDaily->avg_position, 0.0001);

        // Page-level `asatech` keeps both separate article positions (1.4 & 5.3333)
        $asatechPages = KeywordPageMetric::where('query', 'asatech')->orderByDesc('impressions')->get();
        $this->assertCount(2, $asatechPages);
        $this->assertSame($articleA->id, $asatechPages[0]->article_id);
        $this->assertSame('Panduan Jasa Pasang CCTV', $asatechPages[0]->page_title);
        $this->assertEqualsWithDelta(1.4, (float) $asatechPages[0]->avg_position, 0.0001);
        $this->assertSame($articleB->id, $asatechPages[1]->article_id);
        $this->assertEqualsWithDelta(5.3333, (float) $asatechPages[1]->avg_position, 0.0001);

        // Distinct URLs with similar slugs remain separate rows with null page_title
        $this->assertSame(2, KeywordPageMetric::where('query', 'service kamera pengawas')->count());
        $unmatched = KeywordPageMetric::where('page_url', 'https://blog.example.test/halaman-tanpa-judul/')->firstOrFail();
        $this->assertNull($unmatched->article_id);
        $this->assertNull($unmatched->page_title);

        // 2. Re-sync identical data -> 0 new inserts, 12 updated, 12 duplicates prevented, zero row growth
        $dailyCount = KeywordDailyMetric::count();
        $pageCount = KeywordPageMetric::count();
        $second = $syncService->requestSync($connection, 'manual', '2026-12-01', '2026-12-10', $admin, runSync: true);
        $this->assertSame(SyncStatus::Completed, $second['sync']->status);
        $this->assertSame(0, $second['sync']->rows_saved);
        $this->assertSame(12, $second['sync']->rows_updated);
        $this->assertSame(12, $second['sync']->duplicates_prevented);
        $this->assertSame($dailyCount, KeywordDailyMetric::count());
        $this->assertSame($pageCount, KeywordPageMetric::count());

        // 3. Failing sync preserves ALL historical metrics intact
        $failNext = true;
        $third = $syncService->requestSync($connection, 'manual', '2026-12-01', '2026-12-10', $admin, runSync: true);
        $this->assertSame(SyncStatus::Failed, $third['sync']->status);
        $this->assertSame('GSC_PERMISSION_DENIED', $third['sync']->error_code);
        $this->assertSame($dailyCount, KeywordDailyMetric::count());
        $this->assertSame($pageCount, KeywordPageMetric::count());
    }

    public function test_weighted_multi_day_aggregation_ctr_and_api_pagination_across_multiple_pages(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $connection = $this->createConnectedGsc($admin);

        // Test multi-page GSC pagination with rowLimit = 2 (2 pages for query+date, 2 pages for query+page+date = 4 requests total)
        Http::fake(function (Request $request) {
            $data = $request->data();
            $dims = $data['dimensions'] ?? [];
            $startRow = (int) ($data['startRow'] ?? 0);

            if ($dims === ['query', 'date']) {
                if ($startRow === 0) {
                    return Http::response([
                        'rows' => [
                            // Day 1: 100 impressions at position 2.0 (10 clicks)
                            ['keys' => ['multi day kw', '2026-12-08'], 'clicks' => 10, 'impressions' => 100, 'ctr' => 0.1, 'position' => 2.0],
                            // Day 2: 10 impressions at position 20.0 (0 clicks)
                            ['keys' => ['multi day kw', '2026-12-09'], 'clicks' => 0, 'impressions' => 10, 'ctr' => 0.0, 'position' => 20.0],
                        ],
                    ], 200);
                }

                // Page 2 (< rowLimit=2 -> pagination completes)
                return Http::response([
                    'rows' => [
                        ['keys' => ['second page kw', '2026-12-09'], 'clicks' => 3, 'impressions' => 30, 'ctr' => 0.1, 'position' => 10.4],
                    ],
                ], 200);
            }

            if ($dims === ['query', 'page', 'date']) {
                if ($startRow === 0) {
                    return Http::response([
                        'rows' => [
                            ['keys' => ['multi day kw', 'https://blog.example.test/post-a', '2026-12-08'], 'clicks' => 10, 'impressions' => 100, 'ctr' => 0.1, 'position' => 2.0],
                            ['keys' => ['multi day kw', 'https://blog.example.test/post-a', '2026-12-09'], 'clicks' => 0, 'impressions' => 10, 'ctr' => 0.0, 'position' => 20.0],
                        ],
                    ], 200);
                }

                return Http::response(['rows' => []], 200);
            }

            return Http::response(['rows' => []], 200);
        });

        $history = KeywordSyncHistory::query()->create([
            'connection_id' => $connection->id,
            'property_url' => (string) $connection->property_url,
            'search_type' => 'web',
            'sync_type' => 'manual',
            'status' => SyncStatus::Queued,
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-09',
        ]);

        $completed = app(KeywordMonitorSyncService::class)->execute($history, rowLimit: 2, baseBackoffMs: 0);

        $this->assertSame(SyncStatus::Completed, $completed->status);
        $this->assertSame(4, $completed->requests_count); // 2 paginated calls for [query,date] + 2 for [query,page,date]
        $this->assertTrue($completed->fetch_completed);
        $this->assertSame(2, $completed->keywords_processed);

        // Verify impression-weighted average position: (100*2.0 + 10*20.0) / 110 = 400 / 110 = 3.6364 (NOT arithmetic mean 11.0!)
        // Verify aggregate CTR: (10 + 0) / (100 + 10) = 10 / 110 = 0.0909 (NOT average of 0.1 and 0.0 = 0.05!)
        $overview = app(KeywordMonitorQueryService::class)->getOverview(
            $connection,
            '2026-12-08',
            '2026-12-09',
            device: 'all',
            countryCode: 'all',
        );
        $byQuery = collect($overview['keywords']->items())->keyBy('query');

        $multi = $byQuery->get('multi day kw');
        $this->assertNotNull($multi);
        $this->assertSame(10, $multi['clicks']);
        $this->assertSame(110, $multi['impressions']);
        $this->assertEqualsWithDelta(400 / 110, $multi['avg_position'], 0.001);
        $this->assertEqualsWithDelta(10 / 110, $multi['ctr'], 0.0001);
        $this->assertSame('Rentang posisi rata-rata 1–10', $multi['position_meta']['range_label']);
        // No previous period data -> explicitly "Data pembanding tidak tersedia"
        $this->assertSame('unavailable', $multi['change']['status']);
        $this->assertSame('Data pembanding tidak tersedia', $multi['change']['label']);

        // `second page kw` with position 10.4 MUST be in range 11-20 (NOT 1-10!)
        $secondKw = $byQuery->get('second page kw');
        $this->assertNotNull($secondKw);
        $this->assertSame('Rentang posisi rata-rata 11–20', $secondKw['position_meta']['range_label']);
    }

    public function test_manual_and_automatic_sync_prevent_duplicate_concurrent_runs_and_respect_rbac(): void
    {
        Queue::fake();

        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $management = User::factory()->create(['role' => UserRole::Management, 'is_active' => true]);

        $this->actingAs($admin)
            ->post(route('keywords.sync'))
            ->assertRedirect(route('keywords.index', ['device' => 'desktop', 'country' => 'ID']))
            ->assertSessionHas('error');

        $this->createConnectedGsc($admin);

        $this->actingAs($management)
            ->post(route('keywords.sync'))
            ->assertForbidden();

        $this->actingAs($staff)
            ->post(route('keywords.sync'))
            ->assertRedirect(route('keywords.index', ['device' => 'desktop', 'country' => 'ID']))
            ->assertSessionHas('status');

        Queue::assertPushed(SyncKeywordMonitorJob::class, 1);
        $firstSync = KeywordSyncHistory::firstOrFail();
        $this->assertSame('keyword_monitor', $firstSync->sync_scope);

        // Duplicate manual click for keyword_monitor is skipped, while automatic dispatch for article_performance runs independently
        $this->actingAs($admin)->post(route('keywords.sync'))->assertRedirect(route('keywords.index', ['device' => 'desktop', 'country' => 'ID']));
        Artisan::call('app:dispatch-keyword-monitor-sync');
        // 1 (manual keyword_monitor) + 1 (automatic article_performance; automatic keyword_monitor skipped while queued) = 2
        Queue::assertPushed(SyncKeywordMonitorJob::class, 2);

        $this->actingAs($management)
            ->getJson(route('keywords.sync.status', $firstSync))
            ->assertOk()
            ->assertJson([
                'id' => $firstSync->id,
                'sync_scope' => 'keyword_monitor',
                'status' => 'queued',
                'is_terminal' => false,
            ]);

        KeywordSyncHistory::query()->update(['status' => SyncStatus::Completed, 'finished_at' => now()]);
        Artisan::call('app:dispatch-keyword-monitor-sync');
        // Dispatches 2 separate weekly sync jobs: keyword_monitor + article_performance
        Queue::assertPushed(SyncKeywordMonitorJob::class, 4);
        $this->assertSame('automatic', KeywordSyncHistory::latest('id')->firstOrFail()->sync_type);
    }

    public function test_ui_displays_website_vs_article_positions_filters_pagination_and_detail_view(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $connection = $this->createConnectedGsc($admin);
        $propertyHash = GscPerformanceRow::hashProperty((string) $connection->property_url);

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

        $q1 = 'jasa pasang cctv kantor';
        $q1Hash = KeywordDailyMetric::hashQuery($q1);
        KeywordDailyMetric::create([
            'connection_id' => $connection->id, 'property_hash' => $propertyHash, 'search_type' => 'web',
            'device' => 'desktop', 'country_code' => 'ID',
            'query' => $q1, 'query_hash' => $q1Hash, 'data_date' => $prevDay,
            'clicks' => 5, 'impressions' => 100, 'ctr' => 0.05, 'avg_position' => 8.0,
        ]);
        KeywordDailyMetric::create([
            'connection_id' => $connection->id, 'property_hash' => $propertyHash, 'search_type' => 'web',
            'device' => 'desktop', 'country_code' => 'ID',
            'query' => $q1, 'query_hash' => $q1Hash, 'data_date' => $today,
            'clicks' => 25, 'impressions' => 400, 'ctr' => 0.0625, 'avg_position' => 3.4,
        ]);
        KeywordPageMetric::create([
            'connection_id' => $connection->id, 'property_hash' => $propertyHash, 'search_type' => 'web',
            'device' => 'desktop', 'country_code' => 'ID',
            'query' => $q1, 'query_hash' => $q1Hash,
            'page_url' => $article1->url, 'page_url_hash' => $article1->normalized_url_hash,
            'article_id' => $article1->id, 'page_title' => $article1->title,
            'data_date' => $today, 'clicks' => 20, 'impressions' => 300, 'ctr' => 0.066, 'avg_position' => 3.0,
        ]);
        KeywordPageMetric::create([
            'connection_id' => $connection->id, 'property_hash' => $propertyHash, 'search_type' => 'web',
            'device' => 'desktop', 'country_code' => 'ID',
            'query' => $q1, 'query_hash' => $q1Hash,
            'page_url' => $article2->url, 'page_url_hash' => $article2->normalized_url_hash,
            'article_id' => $article2->id, 'page_title' => $article2->title,
            'data_date' => $today, 'clicks' => 5, 'impressions' => 100, 'ctr' => 0.05, 'avg_position' => 6.2,
        ]);

        for ($i = 2; $i <= 22; $i++) {
            $q = "keyword uji nomor {$i}";
            $pos = match (true) {
                $i <= 10 => 10.4,
                $i <= 16 => 25.2,
                default => 35.8,
            };
            KeywordDailyMetric::create([
                'connection_id' => $connection->id, 'property_hash' => $propertyHash, 'search_type' => 'web',
                'device' => 'desktop', 'country_code' => 'ID',
                'query' => $q, 'query_hash' => KeywordDailyMetric::hashQuery($q), 'data_date' => $today,
                'clicks' => 1, 'impressions' => 50 - $i, 'ctr' => 0.02, 'avg_position' => $pos,
            ]);
        }

        $response = $this->actingAs($admin)->get(route('keywords.index'));
        $response->assertOk()
            ->assertSee('Keyword Monitor')
            ->assertSee('Posisi Rata-rata')
            ->assertSee('Posisi yang ditampilkan merupakan posisi rata-rata dari Google Search Console')
            ->assertSee('Total Clicks')
            ->assertSee('Total Impressions')
            ->assertSee('Average CTR')
            ->assertSee('nb-sticky-table-wrap')
            ->assertSee($q1)
            ->assertSee('3.4')
            ->assertSee('10.4')
            ->assertSee('2 artikel')
            ->assertSee('page=2')
            // Must NEVER convert GSC decimals into fake integer rankings (#3, #11) or claim actual Google pages
            ->assertDontSee('Sekitar #3')
            ->assertDontSee('>#3<', false)
            ->assertDontSee('>#11<', false)
            ->assertDontSee('Halaman 1')
            ->assertDontSee('SERP Ranking');

        $this->assertSame(1, substr_count($response->getContent(), 'nb-nav-link is-active'));

        // Detail page displays GSC clicks/impressions/CTR, Average Position (GSC), and BOTH articles with individual positions
        $detailResp = $this->actingAs($admin)->get(route('keywords.show', $q1Hash));
        $detailResp->assertOk()
            ->assertSee('Average Position (GSC)')
            ->assertSee('3.4')
            ->assertSee('3.0')
            ->assertSee('6.2')
            ->assertSee('Artikel Utama CCTV')
            ->assertSee('Artikel Kedua CCTV')
            ->assertDontSee('Halaman 1');
        $this->assertSame(1, substr_count($detailResp->getContent(), 'nb-nav-link is-active'));
    }
}
