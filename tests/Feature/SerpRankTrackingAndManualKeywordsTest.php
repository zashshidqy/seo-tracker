<?php

namespace Tests\Feature;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Jobs\RunSerpRankCheckJob;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\KeywordDailyMetric;
use App\Models\ManagedKeyword;
use App\Models\SerpRankSnapshot;
use App\Models\SerpSyncHistory;
use App\Models\User;
use App\Services\Serp\Providers\DataForSeoSerpProvider;
use App\Services\Serp\SerpRankSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SerpRankTrackingAndManualKeywordsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'seo.allowed_hosts' => ['asatechid.com'],
            'seo.serp.provider' => 'dataforseo',
            'seo.serp.rate_limit_delay_ms' => 0,
            'seo.serp.max_requests_per_minute' => 100,
            'seo.serp.providers.dataforseo.login' => 'test-login@example.test',
            'seo.serp.providers.dataforseo.password' => 'super-secret-dataforseo-pass',
        ]);

        RateLimiter::clear('serp-provider-rate:dataforseo');
        RateLimiter::clear('serp-provider-rate:serpapi');
    }

    public function test_manual_keyword_crud_validation_duplicate_rejection_and_history_preserving_delete(): void
    {
        $staff = User::factory()->seoStaff()->create();
        $article = Article::factory()->create([
            'url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'normalized_url' => 'https://asatechid.com/jasa-pasang-cctv',
            'title' => 'Jasa Pasang CCTV',
        ]);

        // Create valid keyword with Indonesia defaults & Desktop + Mobile enabled
        $createResp = $this->actingAs($staff)->post(route('manage-keywords.store'), [
            'keyword' => 'jasa pasang cctv',
            'target_url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
            'notes' => 'Target utama',
        ]);
        $keyword = ManagedKeyword::query()->firstOrFail();
        $createResp->assertRedirect(route('manage-keywords.show', $keyword));

        $this->assertSame('ID', $keyword->country_code);
        $this->assertSame('Indonesia (Nationwide)', $keyword->location_name);
        $this->assertSame('id', $keyword->language_code);
        $this->assertSame(30, $keyword->search_depth);
        $this->assertSame($article->id, $keyword->article_id);
        $this->assertCount(2, $keyword->trackingConfigurations);
        $this->assertNotNull($keyword->configurationFor(SerpDevice::Desktop));
        $this->assertNotNull($keyword->configurationFor(SerpDevice::Mobile));

        // Duplicate keyword with same Indonesia/id config is rejected
        $dupResp = $this->actingAs($staff)->post(route('manage-keywords.store'), [
            'keyword' => 'Jasa Pasang CCTV',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ]);
        $dupResp->assertSessionHasErrors('keyword');

        // External target URL outside allowlist is rejected
        $badUrlResp = $this->actingAs($staff)->post(route('manage-keywords.store'), [
            'keyword' => 'palang parkir otomatis',
            'target_url' => 'https://evil-competitor.example/palang-parkir',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ]);
        $badUrlResp->assertSessionHasErrors('target_url');

        // Edit keyword & toggle active
        $this->actingAs($staff)->put(route('manage-keywords.update', $keyword), [
            'keyword' => 'jasa pasang cctv bekasi',
            'target_url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 0,
            'notes' => 'Updated note',
        ])->assertRedirect(route('manage-keywords.show', $keyword));

        $keyword->refresh();
        $this->assertSame('jasa pasang cctv bekasi', $keyword->keyword);
        $this->assertTrue($keyword->configurationFor(SerpDevice::Desktop)->is_active);
        $this->assertFalse($keyword->configurationFor(SerpDevice::Mobile)->is_active);

        $this->actingAs($staff)->patch(route('manage-keywords.toggle-active', $keyword))
            ->assertRedirect();
        $this->assertFalse($keyword->fresh()->is_active);

        // Attach a snapshot then soft-delete: snapshot history MUST be preserved!
        $desktopConfig = $keyword->configurationFor(SerpDevice::Desktop);
        SerpRankSnapshot::query()->create([
            'managed_keyword_id' => $keyword->id,
            'tracking_configuration_id' => $desktopConfig->id,
            'snapshot_key' => hash('sha256', 'preserve-me'),
            'provider' => 'dataforseo',
            'country_code' => 'ID',
            'location_name' => 'Indonesia (Nationwide)',
            'location_code' => DataForSeoSerpProvider::INDONESIA_LOCATION_CODE,
            'language_code' => 'id',
            'device' => SerpDevice::Desktop,
            'search_depth' => 30,
            'checked_at' => now(),
            'status' => SerpCheckStatus::Found,
            'domain_rank' => 4,
            'best_url' => 'https://asatechid.com/jasa-pasang-cctv/',
        ]);

        $this->actingAs($staff)->delete(route('manage-keywords.destroy', $keyword))
            ->assertRedirect(route('manage-keywords.index'));

        $this->assertSoftDeleted('managed_keywords', ['id' => $keyword->id]);
        $this->assertDatabaseHas('serp_rank_snapshots', ['managed_keyword_id' => $keyword->id, 'domain_rank' => 4]);
    }

    public function test_dataforseo_uses_indonesia_nationwide_code_2360_separates_desktop_mobile_and_handles_partial_failure(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('manage-keywords.store'), [
            'keyword' => 'asatech',
            'target_url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ]);
        $keyword = ManagedKeyword::query()->firstOrFail();

        // Also create an inactive keyword that MUST NOT be checked
        $this->actingAs($admin)->post(route('manage-keywords.store'), [
            'keyword' => 'inactive keyword',
            'is_active' => 0,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ]);

        $capturedPayloads = [];

        Http::fake(function ($request) use (&$capturedPayloads) {
            $body = $request->data();
            $task = $body[0] ?? [];
            $capturedPayloads[] = $task;

            // Desktop succeeds with two company URLs; Mobile fails with HTTP 402 (non-retryable)
            if (($task['device'] ?? '') === 'desktop') {
                return Http::response([
                    'status_code' => 20000,
                    'status_message' => 'Ok.',
                    'tasks' => [[
                        'id' => 'dfs-desktop-req-001',
                        'status_code' => 20000,
                        'status_message' => 'Ok.',
                        'cost' => 0.006,
                        'result' => [[
                            'items' => [
                                ['type' => 'paid', 'rank_group' => 1, 'url' => 'https://ad.example', 'title' => 'Ad'],
                                ['type' => 'organic', 'rank_group' => 1, 'url' => 'https://asatechid.com/', 'title' => 'ASATECH Home'],
                                ['type' => 'organic', 'rank_group' => 6, 'url' => 'https://asatechid.com/jasa-pasang-cctv/', 'title' => 'CCTV Page'],
                            ],
                        ]],
                    ]],
                ], 200);
            }

            return Http::response(['status_code' => 40200, 'status_message' => 'Payment Required'], 402);
        });

        /** @var SerpRankSyncService $syncService */
        $syncService = app(SerpRankSyncService::class);
        $result = $syncService->requestSync(
            syncType: 'manual',
            deviceScope: 'both',
            keyword: null,
            actor: $admin,
            runSync: true,
        );

        $sync = $result['sync'];
        $this->assertSame(SerpSyncHistory::STATUS_PARTIAL, $sync->status);
        $this->assertSame(2, $sync->total_checks); // Only the active keyword's 2 devices (inactive skipped!)
        $this->assertSame(1, $sync->completed_checks);
        $this->assertSame(1, $sync->failed_checks);

        // Verify official Indonesia nationwide location_code=2360 (never Jakarta) and depth=30
        $this->assertCount(2, $capturedPayloads);
        foreach ($capturedPayloads as $payload) {
            $this->assertSame(2360, $payload['location_code']);
            $this->assertSame('id', $payload['language_code']);
            $this->assertSame(30, $payload['depth']);
            $this->assertArrayNotHasKey('location_name', $payload);
        }

        $desktopSnap = SerpRankSnapshot::query()->where('device', SerpDevice::Desktop->value)->firstOrFail();
        $mobileSnap = SerpRankSnapshot::query()->where('device', SerpDevice::Mobile->value)->firstOrFail();

        $this->assertSame(SerpCheckStatus::Found, $desktopSnap->status);
        $this->assertSame(1, $desktopSnap->domain_rank);
        $this->assertTrue($desktopSnap->target_url_found);
        $this->assertSame(6, $desktopSnap->target_url_rank);
        $this->assertCount(2, $desktopSnap->matched_urls);
        $this->assertSame('dfs-desktop-req-001', $desktopSnap->provider_request_id);

        // Mobile failed cleanly — MUST NOT inherit Desktop rank or become 30+ / not_found
        $this->assertSame(SerpCheckStatus::Failed, $mobileSnap->status);
        $this->assertNull($mobileSnap->domain_rank);

        // UI tabs render separately and NEVER leak provider password
        $desktopPage = $this->actingAs($admin)->get(route('keywords.index', ['tab' => 'desktop']));
        $desktopPage->assertOk();
        $desktopPage->assertSee('Indonesia (Nationwide)');
        $desktopPage->assertSee('#1');
        $desktopPage->assertDontSee('super-secret-dataforseo-pass');

        $mobilePage = $this->actingAs($admin)->get(route('keywords.index', ['tab' => 'mobile']));
        $mobilePage->assertOk();
        $mobilePage->assertSee('Gagal diperiksa');
        $mobilePage->assertDontSee('super-secret-dataforseo-pass');

        $comparePage = $this->actingAs($admin)->get(route('keywords.index', ['tab' => 'compare']));
        $comparePage->assertOk();
        $comparePage->assertSee('Hanya ditemukan di Desktop');
    }

    public function test_serpapi_driver_uses_country_level_indonesia_without_jakarta_and_retries_429_rate_limit(): void
    {
        config([
            'seo.serp.provider' => 'serpapi',
            'seo.serp.providers.serpapi.api_key' => 'secret-serpapi-key-xyz',
        ]);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('manage-keywords.store'), [
            'keyword' => 'palang parkir otomatis',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ]);
        $keyword = ManagedKeyword::query()->firstOrFail();

        $attempts = 0;
        $capturedUrls = [];

        Http::fake(function ($request) use (&$attempts, &$capturedUrls) {
            $attempts++;
            $capturedUrls[] = $request->url();

            // First call hits 429 rate limit -> automatic limited retry succeeds!
            if ($attempts === 1) {
                return Http::response(['error' => 'Rate limited'], 429);
            }

            if (str_contains($request->url(), 'device=desktop')) {
                return Http::response([
                    'search_metadata' => ['id' => 'serpapi-desktop-1'],
                    'organic_results' => [
                        ['position' => 14, 'link' => 'https://asatechid.com/palang-parkir/', 'title' => 'Palang Parkir'],
                    ],
                ], 200);
            }

            return Http::response([
                'search_metadata' => ['id' => 'serpapi-mobile-1'],
                'organic_results' => [
                    ['position' => 8, 'link' => 'https://asatechid.com/palang-parkir/', 'title' => 'Palang Parkir Mobile'],
                ],
            ], 200);
        });

        $result = app(SerpRankSyncService::class)->requestSync(
            syncType: 'manual',
            deviceScope: 'both',
            keyword: $keyword,
            actor: $admin,
            runSync: true,
        );

        $this->assertSame(SerpSyncHistory::STATUS_COMPLETED, $result['sync']->status);
        $this->assertSame(3, $attempts); // 1 rate-limited + 1 desktop retry + 1 mobile

        foreach ($capturedUrls as $url) {
            $this->assertStringContainsString('gl=id', $url);
            $this->assertStringContainsString('hl=id', $url);
            $this->assertStringContainsString('location=Indonesia', $url);
            $this->assertStringNotContainsString('Jakarta', $url);
            $this->assertStringContainsString('num=30', $url);
        }

        $desktopSnap = SerpRankSnapshot::query()->where('device', SerpDevice::Desktop->value)->firstOrFail();
        $mobileSnap = SerpRankSnapshot::query()->where('device', SerpDevice::Mobile->value)->firstOrFail();
        $this->assertSame(14, $desktopSnap->domain_rank);
        $this->assertSame(8, $mobileSnap->domain_rank);

        // Detail page shows Mobile unggul 6 posisi without averaging (never shows 11)
        $detailResp = $this->actingAs($admin)->get(route('manage-keywords.show', ['managedKeyword' => $keyword, 'tab' => 'compare']));
        $detailResp->assertOk();
        $detailResp->assertSee('#14');
        $detailResp->assertSee('#8');
        $detailResp->assertSee('Mobile unggul 6 posisi');
        $detailResp->assertDontSee('secret-serpapi-key-xyz');
    }

    public function test_unconfigured_provider_never_fabricates_ranks_and_never_uses_gsc_as_fallback(): void
    {
        config([
            'seo.serp.provider' => 'dataforseo',
            'seo.serp.providers.dataforseo.login' => '',
            'seo.serp.providers.dataforseo.password' => '',
        ]);

        $admin = User::factory()->admin()->create();
        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'https://asatechid.com/',
        ]);

        // Seed real GSC data for the same keyword — MUST stay strictly separate!
        KeywordDailyMetric::query()->create([
            'connection_id' => $connection->id,
            'property_url' => 'https://asatechid.com/',
            'property_hash' => hash('sha256', 'https://asatechid.com/'),
            'search_type' => 'web',
            'query' => 'asatech',
            'query_hash' => hash('sha256', 'asatech'),
            'data_date' => '2026-12-09',
            'clicks' => 5,
            'impressions' => 25,
            'ctr' => 0.2,
            'avg_position' => 2.4,
        ]);

        $this->actingAs($admin)->post(route('manage-keywords.store'), [
            'keyword' => 'asatech',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ]);
        $keyword = ManagedKeyword::query()->firstOrFail();

        // Attempting sync must fail cleanly with SERP_PROVIDER_UNCONFIGURED & 0 snapshots created
        $result = app(SerpRankSyncService::class)->requestSync('manual', 'both', $keyword, $admin, true);
        $this->assertTrue($result['provider_unconfigured']);
        $this->assertSame('SERP_PROVIDER_UNCONFIGURED', $result['sync']->error_code);
        $this->assertSame(0, SerpRankSnapshot::query()->count());

        // Detail page shows Provider belum dikonfigurasi for SERP, while showing GSC Average Position 2.4 in its separate section
        $showResp = $this->actingAs($admin)->get(route('manage-keywords.show', $keyword));
        $showResp->assertOk();
        $showResp->assertSee('Provider belum dikonfigurasi');
        $showResp->assertSee('Google Search Console (Data Performa Terpisah)');
        $showResp->assertSee('2.4');
    }

    public function test_automatic_weekly_command_dispatches_queued_job_and_prevents_duplicates(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('manage-keywords.store'), [
            'keyword' => 'jasa it consultant',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ]);

        $this->artisan('app:dispatch-serp-rank-sync --type=automatic --device=both')
            ->assertSuccessful();

        Queue::assertPushed(RunSerpRankCheckJob::class, 1);
        $this->assertDatabaseHas('serp_sync_histories', [
            'sync_type' => 'automatic',
            'device_scope' => 'both',
            'status' => SerpSyncHistory::STATUS_QUEUED,
            'total_checks' => 2,
        ]);

        // Second dispatch while first is still queued MUST be skipped (duplicate prevention)
        $this->artisan('app:dispatch-serp-rank-sync --type=automatic --device=both')
            ->assertSuccessful();

        Queue::assertPushed(RunSerpRankCheckJob::class, 1);
    }
}
