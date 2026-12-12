<?php

namespace Tests\Feature;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\KeywordDailyMetric;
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

    public function test_serp_ranking_manual_keyword_crud_duplicate_rejection_and_allowlist_validation(): void
    {
        $staff = User::factory()->seoStaff()->create();
        $article = Article::factory()->create([
            'url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'normalized_url' => 'https://asatechid.com/jasa-pasang-cctv',
            'title' => 'Jasa Pasang CCTV Profesional',
        ]);

        $this->actingAs($staff)->post(route('serp-ranking.store'), [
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
        $this->actingAs($staff)->post(route('serp-ranking.store'), [
            'keyword' => 'Jasa Pasang CCTV',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ])->assertSessionHasErrors('keyword');

        // Target URL outside allowlist rejected
        $this->actingAs($staff)->post(route('serp-ranking.store'), [
            'keyword' => 'palang parkir otomatis',
            'target_url' => 'https://competitor.example/palang-parkir',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ])->assertSessionHasErrors('target_url');

        // Edit, toggle, soft delete
        $this->actingAs($staff)->put(route('serp-ranking.update', $keyword), [
            'keyword' => 'jasa pasang cctv bekasi',
            'target_url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ])->assertRedirect(route('serp-ranking.show', $keyword));

        $this->assertSame('jasa pasang cctv bekasi', $keyword->fresh()->keyword);

        $this->actingAs($staff)->patch(route('serp-ranking.toggle-active', $keyword))->assertRedirect();
        $this->assertFalse($keyword->fresh()->is_active);

        $this->actingAs($staff)->delete(route('serp-ranking.destroy', $keyword))
            ->assertRedirect(route('serp-ranking.index'));
        $this->assertSoftDeleted('managed_keywords', ['id' => $keyword->id]);
    }

    public function test_enforces_organic_integer_bounds_statuses_desktop_mobile_table_and_legacy_guard(): void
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

        $this->actingAs($staff)->post(route('serp-ranking.store'), [
            'keyword' => 'jasa pasang cctv',
            'target_url' => 'https://asatechid.com/harga-cctv/',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ]);
        $keyword = ManagedKeyword::query()->firstOrFail();

        // Reject decimal 3.4, 0, 31, and external URL
        foreach (['3.4', '0', '31'] as $invalidPos) {
            $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
                'managed_keyword_id' => $keyword->id,
                'device' => 'desktop',
                'status' => 'found',
                'results' => [
                    ['position' => $invalidPos, 'url' => 'https://asatechid.com/jasa-pasang-cctv/'],
                ],
            ])->assertSessionHasErrors('results.0.position');
        }

        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'results' => [
                ['position' => '1', 'url' => 'https://competitor.example/cctv'],
            ],
        ])->assertSessionHasErrors('results.0.url');

        // Record Desktop Check #1 (#10 & #18) and #2 (#1 & #12)
        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'checked_at' => '2026-12-01T10:00',
            'results' => [
                ['position' => '18', 'url' => 'https://asatechid.com/harga-cctv/', 'title' => 'Harga CCTV'],
                ['position' => '10', 'url' => 'https://asatechid.com/jasa-pasang-cctv/', 'title' => 'Jasa CCTV'],
            ],
        ])->assertRedirect();

        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'checked_at' => '2026-12-08T10:00',
            'results' => [
                ['position' => '1', 'url' => 'https://asatechid.com/jasa-pasang-cctv/', 'title' => 'Jasa CCTV'],
                ['position' => '12', 'url' => 'https://asatechid.com/harga-cctv/', 'title' => 'Harga CCTV'],
            ],
        ])->assertRedirect();

        // Record Mobile Check #1: incomplete_check (MUST NOT become 30+!)
        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'mobile',
            'status' => 'incomplete_check',
            'organic_results_checked' => 15,
            'checked_at' => '2026-12-08T10:15',
        ])->assertRedirect();

        $incompleteSnap = SerpRankSnapshot::query()->where('device', SerpDevice::Mobile->value)->firstOrFail();
        $this->assertSame(SerpCheckStatus::IncompleteCheck, $incompleteSnap->status);
        $this->assertSame(15, $incompleteSnap->total_organic_results_checked);

        // Record Mobile Check #2: not_found_within_limit after 30 organic checked -> 30+
        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'mobile',
            'status' => 'not_found_within_limit',
            'checked_at' => '2026-12-10T10:15',
            'notes' => '30 hasil organik mobile sudah dicek',
        ])->assertRedirect();

        // Inject a legacy non-manual snapshot to verify it is NEVER shown as organic ranking and triggers warning!
        $desktopConfig = $keyword->configurationFor(SerpDevice::Desktop);
        SerpRankSnapshot::query()->create([
            'managed_keyword_id' => $keyword->id,
            'tracking_configuration_id' => $desktopConfig->id,
            'snapshot_key' => hash('sha256', 'legacy-invalid-source'),
            'provider' => 'legacy_gsc_estimate',
            'source_type' => 'legacy_invalid',
            'country_code' => 'ID',
            'location_name' => 'Indonesia (Umum)',
            'language_code' => 'id',
            'device' => SerpDevice::Desktop,
            'search_depth' => 30,
            'checked_at' => now()->addMinute(),
            'status' => SerpCheckStatus::Found,
            'domain_rank' => 29,
        ]);

        $this->assertSame(4, ManualSerpResultUrl::query()->count());

        // Main compact SERP Ranking table shows Desktop #1, Mobile 30+, Halaman "1 / 30+", sticky header, and legacy warning
        $allTab = $this->actingAs($staff)->get(route('serp-ranking.index'));
        $allTab->assertOk()
            ->assertSee('nb-sticky-table-wrap')
            ->assertSee('Keyword')
            ->assertSee('Artikel / URL')
            ->assertSee('Desktop')
            ->assertSee('Mobile')
            ->assertSee('Halaman')
            ->assertSee('#1')
            ->assertSee('30+')
            ->assertSee('1 / 30+')
            ->assertSee('Data Lama Memerlukan Pemeriksaan Ulang')
            // Legacy rank #29 MUST NOT override the genuine manual #1
            ->assertDontSee('#29');

        // History tabs strictly separated by device
        $historyDesktop = $this->actingAs($staff)->get(route('serp-ranking.index', ['tab' => 'history', 'device' => 'desktop']));
        $historyDesktop->assertOk()
            ->assertSee('Naik 9 posisi')
            ->assertSee('Naik 6 posisi')
            ->assertDontSee('30 hasil organik mobile sudah dicek');

        $historyMobile = $this->actingAs($staff)->get(route('serp-ranking.index', ['tab' => 'history', 'device' => 'mobile']));
        $historyMobile->assertOk()
            ->assertSee('30 hasil organik mobile sudah dicek')
            ->assertSee('Belum diperiksa lengkap');
    }

    public function test_keyword_monitor_links_to_serp_ranking_without_mixing_average_position(): void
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
            'avg_position' => 1.4,
        ]);

        $this->actingAs($admin)->post(route('serp-ranking.store'), [
            'keyword' => 'asatech',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ]);

        // Keyword Monitor shows navigation link 'Lihat di SERP Ranking' but NEVER displays 1.4 or 'Sekitar #1'
        $kwMonitor = $this->actingAs($admin)->get(route('keywords.index'));
        $kwMonitor->assertOk()
            ->assertSee('Lihat di SERP Ranking')
            ->assertSee('20.00%')
            ->assertDontSee('1.4')
            ->assertDontSee('Sekitar #1');

        // SERP Ranking shows 'Belum diperiksa' (—) and NEVER uses GSC 1.4 as fallback
        $serpPage = $this->actingAs($admin)->get(route('serp-ranking.index'));
        $serpPage->assertOk()
            ->assertSee('Belum diperiksa')
            ->assertDontSee('1.4');
    }
}
