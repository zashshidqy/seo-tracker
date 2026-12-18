<?php

namespace Tests\Feature;

use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\KeywordDailyMetric;
use App\Models\KeywordPageMetric;
use App\Models\User;
use App\Services\KeywordMonitor\KeywordMonitorSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArticlePerformanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private GscConnection $connection;

    private string $propertyHash;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'seo.features.keyword_monitor' => true,
            'seo.features.article_performance' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);

        $this->connection = GscConnection::query()->create([
            'user_id' => $this->admin->id,
            'property_url' => 'https://asatechid.com/',
            'encrypted_token' => [
                'access_token' => 'fake-access-token',
                'refresh_token' => 'fake-refresh-token',
            ],
            'token_expires_at' => now()->addHour(),
            'connected_at' => now(),
        ]);

        $this->propertyHash = GscPerformanceRow::hashProperty('https://asatechid.com/');
    }

    public function test_independent_sync_scopes_separate_desktop_mobile_and_country_filters_and_preserve_data_on_failure(): void
    {
        $articleA = Article::factory()->create([
            'created_by' => $this->admin->id,
            'title' => 'Panduan Access Door Lock',
            'url' => 'https://asatechid.com/access-door-lock/',
            'normalized_url' => 'https://asatechid.com/access-door-lock',
        ]);
        $articleB = Article::factory()->create([
            'created_by' => $this->admin->id,
            'title' => 'Daftar Harga Access Door Lock',
            'url' => 'https://asatechid.com/harga-access-door-lock/',
            'normalized_url' => 'https://asatechid.com/harga-access-door-lock',
        ]);

        $failArticleScope = false;
        $capturedFilters = [];

        Http::fake(function (Request $request) use (&$failArticleScope, &$capturedFilters, $articleA, $articleB) {
            $body = $request->data();
            $dims = $body['dimensions'] ?? [];
            $filters = $body['dimensionFilterGroups'][0]['filters'] ?? [];
            $capturedFilters[] = ['dims' => $dims, 'filters' => $filters];

            $deviceExpr = null;
            foreach ($filters as $f) {
                if (($f['dimension'] ?? '') === 'device') {
                    $deviceExpr = $f['expression'];
                }
            }

            if ($dims === ['query', 'date']) {
                if ($deviceExpr === 'DESKTOP') {
                    return Http::response([
                        'rows' => [
                            ['keys' => ['access door lock', '2026-12-09'], 'clicks' => 12, 'impressions' => 100, 'ctr' => 0.12, 'position' => 1.4],
                        ],
                    ], 200);
                }

                return Http::response([
                    'rows' => [
                        ['keys' => ['access door lock', '2026-12-09'], 'clicks' => 8, 'impressions' => 150, 'ctr' => 0.0533, 'position' => 10.7],
                    ],
                ], 200);
            }

            if ($dims === ['query', 'page', 'date']) {
                if ($failArticleScope) {
                    return Http::response(['error' => ['message' => 'Temporary 500']], 500);
                }

                if ($deviceExpr === 'DESKTOP') {
                    return Http::response([
                        'rows' => [
                            // Same keyword with 2 distinct URLs -> each keeps its own average position!
                            ['keys' => ['access door lock', $articleA->url, '2026-12-08'], 'clicks' => 4, 'impressions' => 40, 'ctr' => 0.10, 'position' => 2.1],
                            ['keys' => ['access door lock', $articleA->url, '2026-12-09'], 'clicks' => 6, 'impressions' => 60, 'ctr' => 0.10, 'position' => 1.6],
                            ['keys' => ['access door lock', $articleB->url, '2026-12-09'], 'clicks' => 2, 'impressions' => 30, 'ctr' => 0.0667, 'position' => 14.3],
                            // Same URL (`articleA`) with a SECOND keyword -> separate metrics!
                            ['keys' => ['kunci pintu magnetik', $articleA->url, '2026-12-09'], 'clicks' => 5, 'impressions' => 80, 'ctr' => 0.0625, 'position' => 22.8],
                            // Unmatched URL -> null title, never falls back to another article!
                            ['keys' => ['access door lock', 'https://asatechid.com/halaman-belum-ada-judul/', '2026-12-09'], 'clicks' => 0, 'impressions' => 10, 'ctr' => 0.0, 'position' => 38.4],
                        ],
                    ], 200);
                }

                return Http::response([
                    'rows' => [
                        ['keys' => ['access door lock', $articleA->url, '2026-12-09'], 'clicks' => 7, 'impressions' => 120, 'ctr' => 0.0583, 'position' => 11.2],
                    ],
                ], 200);
            }

            return Http::response(['rows' => []], 200);
        });

        $syncService = app(KeywordMonitorSyncService::class);

        // 1. Sync Keyword Monitor scope ONLY (Desktop + Mobile separately, Indonesia `idn`)
        $kwRun = $syncService->requestSync(
            connection: $this->connection,
            syncType: 'manual',
            startDate: '2026-12-08',
            endDate: '2026-12-09',
            actor: $this->admin,
            runSync: true,
            syncScope: KeywordMonitorSyncService::SCOPE_KEYWORD_MONITOR,
            device: 'desktop_mobile',
            countryCode: 'ID',
        )['sync'];

        $this->assertSame(SyncStatus::Completed, $kwRun->status);
        $this->assertSame(2, KeywordDailyMetric::count());
        $this->assertSame(0, KeywordPageMetric::count());

        // Verify GSC API received exact `DESKTOP` / `MOBILE` + `idn` filters
        $this->assertCount(2, $capturedFilters);
        $this->assertSame('DESKTOP', $capturedFilters[0]['filters'][0]['expression']);
        $this->assertSame('idn', $capturedFilters[0]['filters'][1]['expression']);
        $this->assertSame('MOBILE', $capturedFilters[1]['filters'][0]['expression']);
        $this->assertSame('idn', $capturedFilters[1]['filters'][1]['expression']);

        // 2. Sync Article Performance scope independently
        $artRun = $syncService->requestSync(
            connection: $this->connection,
            syncType: 'manual',
            startDate: '2026-12-08',
            endDate: '2026-12-09',
            actor: $this->admin,
            runSync: true,
            syncScope: KeywordMonitorSyncService::SCOPE_ARTICLE_PERFORMANCE,
            device: 'desktop_mobile',
            countryCode: 'ID',
        )['sync'];

        $this->assertSame(SyncStatus::Completed, $artRun->status);
        $this->assertSame(6, KeywordPageMetric::count());

        // 3. Failed Article Performance sync preserves ALL prior rows & does NOT disturb Keyword Monitor!
        $failArticleScope = true;
        $failedArtRun = $syncService->requestSync(
            connection: $this->connection,
            syncType: 'manual',
            startDate: '2026-12-08',
            endDate: '2026-12-09',
            actor: $this->admin,
            runSync: true,
            syncScope: KeywordMonitorSyncService::SCOPE_ARTICLE_PERFORMANCE,
            device: 'desktop_mobile',
            countryCode: 'ID',
        )['sync'];

        $this->assertSame(SyncStatus::Failed, $failedArtRun->status);
        $this->assertSame(6, KeywordPageMetric::count());
        $this->assertSame(2, KeywordDailyMetric::count());

        // 4. Desktop vs Mobile separation in UI (Keyword Monitor)
        $desktopResp = $this->actingAs($this->admin)
            ->get(route('keywords.index', ['device' => 'desktop', 'country' => 'ID']));
        $desktopResp->assertOk()
            ->assertSee('1.4')
            ->assertDontSee('10.7')
            ->assertDontSee('Sekitar #1')
            ->assertDontSee('Halaman 1')
            ->assertDontSee('SERP Ranking');

        $mobileResp = $this->actingAs($this->admin)
            ->get(route('keywords.index', ['device' => 'mobile', 'country' => 'ID']));
        $mobileResp->assertOk()
            ->assertSee('10.7')
            ->assertDontSee('1.4')
            ->assertDontSee('Sekitar #11')
            ->assertDontSee('Halaman 2');

        // 5. Article Performance table shows each (query, page) separately with exact weighted decimals
        // articleA weighted pos: (40*2.1 + 60*1.6) / 100 = (84 + 96) / 100 = 1.8
        $apDesktop = $this->actingAs($this->admin)
            ->get(route('article-performance.index', ['device' => 'desktop', 'country' => 'ID']));

        $apDesktop->assertOk()
            ->assertSee('Article Performance')
            ->assertSee('Panduan Access Door Lock')
            ->assertSee('Daftar Harga Access Door Lock')
            ->assertSee('Judul belum tersedia')
            ->assertSee('1.8')
            ->assertSee('14.3')
            ->assertSee('22.8')
            ->assertSee('38.4')
            ->assertSee('kunci pintu magnetik')
            ->assertDontSee('11.2'); // Mobile position MUST NOT appear in Desktop view!

        // Exactly 1 active sidebar item on Article Performance
        $this->assertSame(1, substr_count($apDesktop->getContent(), 'nb-nav-link is-active'));

        // Mobile view on Article Performance shows Mobile 11.2 and NOT Desktop 1.8
        $this->actingAs($this->admin)
            ->get(route('article-performance.index', ['device' => 'mobile', 'country' => 'ID']))
            ->assertOk()
            ->assertSee('11.2')
            ->assertDontSee('1.8');

        // 6. Article Performance Detail displays ALL 3 URLs for `access door lock` + per-URL history
        $queryHash = KeywordDailyMetric::hashQuery('access door lock');
        $this->actingAs($this->admin)
            ->get(route('article-performance.show', ['queryHash' => $queryHash, 'device' => 'desktop', 'country' => 'ID']))
            ->assertOk()
            ->assertSee('3 URL Terdeteksi')
            ->assertSee('Panduan Access Door Lock')
            ->assertSee('Daftar Harga Access Door Lock')
            ->assertSee('https://asatechid.com/halaman-belum-ada-judul/')
            ->assertSee('1.8')
            ->assertSee('14.3')
            ->assertSee('38.4')
            ->assertSee('2026-12-08')
            ->assertSee('2026-12-09');
    }

    public function test_empty_gsc_response_and_deactivated_legacy_serp_routes_behave_safely(): void
    {
        Http::fake([
            '*' => Http::response(['rows' => []], 200),
        ]);

        $sync = app(KeywordMonitorSyncService::class)->requestSync(
            connection: $this->connection,
            syncType: 'manual',
            actor: $this->admin,
            runSync: true,
            syncScope: KeywordMonitorSyncService::SCOPE_ARTICLE_PERFORMANCE,
            device: 'desktop',
            countryCode: 'ID',
        )['sync'];

        $this->assertSame(SyncStatus::Completed, $sync->status);
        $this->assertSame(0, $sync->rows_received);
        $this->assertSame(0, KeywordPageMetric::count());

        // Empty state shown honestly (no fake zeros or dummy rankings)
        $this->actingAs($this->admin)
            ->get(route('article-performance.index', ['device' => 'desktop', 'country' => 'ID']))
            ->assertOk()
            ->assertSee('Belum Ada Data Article Performance');

        // Legacy SERP routes redirect cleanly; manual SERP POST endpoints are disabled (404/405)
        $this->actingAs($this->admin)
            ->get('/serp-ranking')
            ->assertRedirect('/article-performance');

        $this->actingAs($this->admin)
            ->get('/manage-keywords')
            ->assertRedirect('/article-performance');

        $this->actingAs($this->admin)
            ->post('/serp-ranking/checks', [])
            ->assertNotFound();
    }
}
