<?php

namespace Tests\Feature;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Enums\SyncStatus;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\KeywordDailyMetric;
use App\Models\KeywordSyncHistory;
use App\Models\ManagedKeyword;
use App\Models\ManualSerpResultUrl;
use App\Models\SerpRankSnapshot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualSerpVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'seo.allowed_hosts' => ['asatechid.com'],
        ]);
    }

    public function test_manual_keyword_crud_duplicate_prevention_and_target_url_allowlist_validation(): void
    {
        $staff = User::factory()->seoStaff()->create();
        $article = Article::factory()->create([
            'url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'normalized_url' => 'https://asatechid.com/jasa-pasang-cctv',
            'title' => 'Jasa Pasang CCTV Profesional',
        ]);

        // Create keyword
        $this->actingAs($staff)->post(route('manage-keywords.store'), [
            'keyword' => 'jasa pasang cctv',
            'target_url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
            'notes' => 'Keyword prioritas',
        ])->assertRedirect();

        $keyword = ManagedKeyword::query()->firstOrFail();
        $this->assertSame('ID', $keyword->country_code);
        $this->assertSame('id', $keyword->language_code);
        $this->assertSame(30, $keyword->search_depth);
        $this->assertSame($article->id, $keyword->article_id);
        $this->assertCount(2, $keyword->trackingConfigurations);

        // Duplicate keyword rejected
        $this->actingAs($staff)->post(route('manage-keywords.store'), [
            'keyword' => 'Jasa Pasang CCTV',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ])->assertSessionHasErrors('keyword');

        // Target URL outside allowlist rejected
        $this->actingAs($staff)->post(route('manage-keywords.store'), [
            'keyword' => 'palang parkir otomatis',
            'target_url' => 'https://competitor.example/palang-parkir',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ])->assertSessionHasErrors('target_url');

        // Edit & toggle active
        $this->actingAs($staff)->put(route('manage-keywords.update', $keyword), [
            'keyword' => 'jasa pasang cctv bekasi',
            'target_url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ])->assertRedirect(route('manage-keywords.show', $keyword));

        $this->assertSame('jasa pasang cctv bekasi', $keyword->fresh()->keyword);

        $this->actingAs($staff)->patch(route('manage-keywords.toggle-active', $keyword))
            ->assertRedirect();
        $this->assertFalse($keyword->fresh()->is_active);

        // Delete preserves historical manual snapshots via soft delete
        $this->actingAs($staff)->delete(route('manage-keywords.destroy', $keyword))
            ->assertRedirect(route('keywords.index', ['tab' => 'manage']));
        $this->assertSoftDeleted('managed_keywords', ['id' => $keyword->id]);
    }

    public function test_records_manual_serp_observations_for_desktop_and_mobile_separately_with_multi_url_and_bounds(): void
    {
        $staff = User::factory()->seoStaff()->create();
        $article1 = Article::factory()->create([
            'url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'normalized_url' => 'https://asatechid.com/jasa-pasang-cctv',
            'title' => 'Jasa Pasang CCTV',
        ]);
        $article2 = Article::factory()->create([
            'url' => 'https://asatechid.com/harga-cctv/',
            'normalized_url' => 'https://asatechid.com/harga-cctv',
            'title' => 'Harga Paket CCTV',
        ]);

        $this->actingAs($staff)->post(route('manage-keywords.store'), [
            'keyword' => 'jasa pasang cctv',
            'target_url' => 'https://asatechid.com/harga-cctv/',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ]);
        $keyword = ManagedKeyword::query()->firstOrFail();

        // Reject out-of-bounds position 31 (limit is strictly 1..30)
        $this->actingAs($staff)->post(route('keywords.manual-checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'results' => [
                ['position' => '31', 'url' => 'https://asatechid.com/jasa-pasang-cctv/', 'title' => 'CCTV'],
            ],
        ])->assertSessionHasErrors('results.0.position');

        // Reject URL outside company allowlist
        $this->actingAs($staff)->post(route('keywords.manual-checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'results' => [
                ['position' => '1', 'url' => 'https://competitor.example/cctv', 'title' => 'Other'],
            ],
        ])->assertSessionHasErrors('results.0.url');

        // Record Desktop Check #1: position 10 & position 18 (multi-URL!)
        $this->actingAs($staff)->post(route('keywords.manual-checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'checked_at' => '2026-12-01T10:00',
            'notes' => 'Cek incognito desktop #1',
            'results' => [
                ['position' => '18', 'url' => 'https://asatechid.com/harga-cctv/', 'title' => 'Harga CCTV'],
                ['position' => '10', 'url' => 'https://asatechid.com/jasa-pasang-cctv/', 'title' => 'Jasa CCTV'],
            ],
        ])->assertRedirect();

        // Record Desktop Check #2: improved to position #1 (appends new snapshot, never overwrites #1!)
        $this->actingAs($staff)->post(route('keywords.manual-checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'checked_at' => '2026-12-08T10:00',
            'notes' => 'Cek incognito desktop #2',
            'results' => [
                ['position' => '1', 'url' => 'https://asatechid.com/jasa-pasang-cctv/', 'title' => 'Jasa CCTV'],
            ],
        ])->assertRedirect();

        // Record Mobile Check #1: position #30 (edge of limit)
        $this->actingAs($staff)->post(route('keywords.manual-checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'mobile',
            'status' => 'found',
            'checked_at' => '2026-12-08T10:15',
            'results' => [
                ['position' => '30', 'url' => 'https://asatechid.com/harga-cctv/', 'title' => 'Harga CCTV Mobile'],
            ],
        ])->assertRedirect();

        // Record Mobile Check #2: not_found_within_limit
        $this->actingAs($staff)->post(route('keywords.manual-checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'mobile',
            'status' => 'not_found_within_limit',
            'checked_at' => '2026-12-10T10:15',
            'notes' => 'Tidak muncul di 30 hasil mobile',
        ])->assertRedirect();

        // Verify 2 Desktop snapshots and 2 Mobile snapshots stored separately (none overwritten!)
        $this->assertSame(2, SerpRankSnapshot::query()->where('device', SerpDevice::Desktop->value)->count());
        $this->assertSame(2, SerpRankSnapshot::query()->where('device', SerpDevice::Mobile->value)->count());
        $this->assertSame(4, ManualSerpResultUrl::query()->count());

        $firstDesktop = SerpRankSnapshot::query()
            ->where('device', SerpDevice::Desktop->value)
            ->orderBy('checked_at')
            ->firstOrFail();
        $this->assertSame(10, $firstDesktop->domain_rank);
        $this->assertSame($article1->id, $firstDesktop->best_article_id);
        $this->assertTrue($firstDesktop->target_url_found);
        $this->assertSame(18, $firstDesktop->target_url_rank);
        $this->assertCount(2, $firstDesktop->resultUrls);

        $latestMobile = SerpRankSnapshot::query()
            ->where('device', SerpDevice::Mobile->value)
            ->orderByDesc('checked_at')
            ->firstOrFail();
        $this->assertSame(SerpCheckStatus::NotFoundWithinLimit, $latestMobile->status);
        $this->assertNull($latestMobile->domain_rank);

        // Verify all 4 Keyword Monitor tabs render cleanly with separated Desktop/Mobile & direct Google link
        $overviewResp = $this->actingAs($staff)->get(route('keywords.index', ['tab' => 'overview']));
        $overviewResp->assertOk();
        $overviewResp->assertSee('Periksa di Google');
        $overviewResp->assertSee('#1');
        $overviewResp->assertSee('Tidak ditemukan');
        $overviewResp->assertSee('Hasil Observasi Manual');
        $overviewResp->assertDontSee('DataForSEO');

        $manageResp = $this->actingAs($staff)->get(route('keywords.index', ['tab' => 'manage']));
        $manageResp->assertOk();
        $manageResp->assertSee('jasa pasang cctv');

        $checksResp = $this->actingAs($staff)->get(route('keywords.index', ['tab' => 'checks']));
        $checksResp->assertOk();
        $checksResp->assertSee('https://www.google.com/search?q=jasa%20pasang%20cctv', false);
        $checksResp->assertSee('JANGAN menghitung');

        $historyDesktop = $this->actingAs($staff)->get(route('keywords.index', ['tab' => 'history', 'device' => 'desktop']));
        $historyDesktop->assertOk();
        $historyDesktop->assertSee('Naik 9');
        $historyDesktop->assertSee('Cek incognito desktop #2');
        $historyDesktop->assertDontSee('Tidak muncul di 30 hasil mobile');

        $historyMobile = $this->actingAs($staff)->get(route('keywords.index', ['tab' => 'history', 'device' => 'mobile']));
        $historyMobile->assertOk();
        $historyMobile->assertSee('Tidak muncul di 30 hasil mobile');
        $historyMobile->assertDontSee('Cek incognito desktop #2');
    }

    public function test_gsc_average_position_stays_strictly_separate_from_unchecked_manual_ranking(): void
    {
        $admin = User::factory()->admin()->create();
        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'https://asatechid.com/',
        ]);

        KeywordDailyMetric::query()->create([
            'connection_id' => $connection->id,
            'property_url' => 'https://asatechid.com/',
            'property_hash' => hash('sha256', 'https://asatechid.com/'),
            'search_type' => 'web',
            'query' => 'asatech',
            'query_hash' => hash('sha256', 'asatech'),
            'data_date' => '2026-12-09',
            'clicks' => 4,
            'impressions' => 20,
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

        // Overview must display 'Belum diperiksa' for manual rankings and '2.4' strictly in GSC column
        $overview = $this->actingAs($admin)->get(route('keywords.index', ['tab' => 'overview']));
        $overview->assertOk();
        $overview->assertSee('Belum diperiksa');
        $overview->assertSee('2.4');

        // Detail page keeps GSC panel strictly separate from unchecked manual observation
        $detail = $this->actingAs($admin)->get(route('manage-keywords.show', $keyword));
        $detail->assertOk();
        $detail->assertSee('Hasil Observasi Manual');
        $detail->assertSee('Belum diperiksa');
        $detail->assertSee('Google Search Console (Data Otomatis Mingguan — Terpisah)');
        $detail->assertSee('2.4');

        // History tab also renders cleanly alongside GSC sync history rows
        KeywordSyncHistory::query()->create([
            'connection_id' => $connection->id,
            'triggered_by' => $admin->id,
            'property_url' => 'https://asatechid.com/',
            'search_type' => 'web',
            'sync_type' => 'automatic',
            'status' => SyncStatus::Completed,
            'start_date' => '2026-12-03',
            'end_date' => '2026-12-09',
            'keywords_processed' => 10,
            'pages_processed' => 5,
            'finished_at' => now(),
        ]);

        $historyWithGsc = $this->actingAs($admin)->get(route('keywords.index', ['tab' => 'history', 'device' => 'desktop']));
        $historyWithGsc->assertOk();
        $historyWithGsc->assertSee('Histori Sinkronisasi Google Search Console');
        $historyWithGsc->assertSee('Otomatis Mingguan');
    }
}
