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

        // Create keyword in SERP Ranking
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

        // Edit & toggle active
        $this->actingAs($staff)->put(route('serp-ranking.update', $keyword), [
            'keyword' => 'jasa pasang cctv bekasi',
            'target_url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ])->assertRedirect(route('serp-ranking.show', $keyword));

        $this->assertSame('jasa pasang cctv bekasi', $keyword->fresh()->keyword);

        $this->actingAs($staff)->patch(route('serp-ranking.toggle-active', $keyword))
            ->assertRedirect();
        $this->assertFalse($keyword->fresh()->is_active);

        // Delete preserves history via soft delete
        $this->actingAs($staff)->delete(route('serp-ranking.destroy', $keyword))
            ->assertRedirect(route('serp-ranking.index'));
        $this->assertSoftDeleted('managed_keywords', ['id' => $keyword->id]);
    }

    public function test_enforces_strict_integer_1_to_30_validation_separates_desktop_mobile_and_tracks_multiple_articles(): void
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

        // Decimal 3.4 MUST be rejected
        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'results' => [
                ['position' => '3.4', 'url' => 'https://asatechid.com/jasa-pasang-cctv/', 'title' => 'CCTV'],
            ],
        ])->assertSessionHasErrors('results.0.position');

        // Position 0 MUST be rejected
        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'results' => [
                ['position' => '0', 'url' => 'https://asatechid.com/jasa-pasang-cctv/', 'title' => 'CCTV'],
            ],
        ])->assertSessionHasErrors('results.0.position');

        // Position 31 MUST be rejected
        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'results' => [
                ['position' => '31', 'url' => 'https://asatechid.com/jasa-pasang-cctv/', 'title' => 'CCTV'],
            ],
        ])->assertSessionHasErrors('results.0.position');

        // External URL MUST be rejected
        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'results' => [
                ['position' => '1', 'url' => 'https://competitor.example/cctv', 'title' => 'Other'],
            ],
        ])->assertSessionHasErrors('results.0.url');

        // Record Desktop Check #1: 2 articles (article1 at #10, target article2 at #18)
        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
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

        // Record Desktop Check #2: article1 improved #10 -> #1, target article2 improved #18 -> #12
        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'desktop',
            'status' => 'found',
            'checked_at' => '2026-12-08T10:00',
            'notes' => 'Cek incognito desktop #2',
            'results' => [
                ['position' => '1', 'url' => 'https://asatechid.com/jasa-pasang-cctv/', 'title' => 'Jasa CCTV'],
                ['position' => '12', 'url' => 'https://asatechid.com/harga-cctv/', 'title' => 'Harga CCTV'],
            ],
        ])->assertRedirect();

        // Record Mobile Check #1: position #30
        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'mobile',
            'status' => 'found',
            'checked_at' => '2026-12-08T10:15',
            'results' => [
                ['position' => '30', 'url' => 'https://asatechid.com/harga-cctv/', 'title' => 'Harga CCTV Mobile'],
            ],
        ])->assertRedirect();

        // Record Mobile Check #2: not_found_within_limit
        $this->actingAs($staff)->post(route('serp-ranking.checks.store'), [
            'managed_keyword_id' => $keyword->id,
            'device' => 'mobile',
            'status' => 'not_found_within_limit',
            'checked_at' => '2026-12-10T10:15',
            'notes' => 'Tidak muncul di 30 hasil mobile',
        ])->assertRedirect();

        $this->assertSame(2, SerpRankSnapshot::query()->where('device', SerpDevice::Desktop->value)->count());
        $this->assertSame(2, SerpRankSnapshot::query()->where('device', SerpDevice::Mobile->value)->count());
        $this->assertSame(5, ManualSerpResultUrl::query()->count());

        $latestDesktop = SerpRankSnapshot::query()
            ->where('device', SerpDevice::Desktop->value)
            ->orderByDesc('checked_at')
            ->firstOrFail();
        $this->assertSame(1, $latestDesktop->domain_rank);
        $this->assertSame($article1->id, $latestDesktop->best_article_id);
        $this->assertTrue($latestDesktop->target_url_found);
        $this->assertSame(12, $latestDesktop->target_url_rank); // Target URL rank != Domain rank!

        $latestMobile = SerpRankSnapshot::query()
            ->where('device', SerpDevice::Mobile->value)
            ->orderByDesc('checked_at')
            ->firstOrFail();
        $this->assertSame(SerpCheckStatus::NotFoundWithinLimit, $latestMobile->status);
        $this->assertNull($latestMobile->domain_rank);

        // Verify SERP Ranking Desktop tab shows both articles, integer ranks, Google link, and per-URL improvement
        $desktopTab = $this->actingAs($staff)->get(route('serp-ranking.index', ['tab' => 'desktop']));
        $desktopTab->assertOk();
        $desktopTab->assertSee('Periksa di Google');
        $desktopTab->assertSee('https://www.google.com/search?q=jasa%20pasang%20cctv', false);
        $desktopTab->assertSee('#1');
        $desktopTab->assertSee('#12');
        $desktopTab->assertSee('Naik 6 posisi'); // Target URL #18 -> #12!
        $desktopTab->assertSee('Jasa Pasang CCTV');
        $desktopTab->assertSee('Harga Paket CCTV');

        // Mobile tab is completely independent
        $mobileTab = $this->actingAs($staff)->get(route('serp-ranking.index', ['tab' => 'mobile']));
        $mobileTab->assertOk();
        $mobileTab->assertSee('Tidak ditemukan');
        $mobileTab->assertDontSee('Cek incognito desktop #2');

        // History tabs strictly separated per device
        $historyDesktop = $this->actingAs($staff)->get(route('serp-ranking.index', ['tab' => 'history', 'device' => 'desktop']));
        $historyDesktop->assertOk();
        $historyDesktop->assertSee('Naik 9 posisi'); // article1 #10 -> #1
        $historyDesktop->assertSee('Naik 6 posisi'); // article2 #18 -> #12
        $historyDesktop->assertDontSee('Tidak muncul di 30 hasil mobile');

        $historyMobile = $this->actingAs($staff)->get(route('serp-ranking.index', ['tab' => 'history', 'device' => 'mobile']));
        $historyMobile->assertOk();
        $historyMobile->assertSee('Tidak muncul di 30 hasil mobile');
        $historyMobile->assertDontSee('Cek incognito desktop #2');
    }

    public function test_keyword_monitor_and_serp_ranking_never_mix_gsc_average_position_with_manual_serp(): void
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

        $this->actingAs($admin)->post(route('serp-ranking.store'), [
            'keyword' => 'asatech',
            'is_active' => 1,
            'track_desktop' => 1,
            'track_mobile' => 1,
        ]);
        $keyword = ManagedKeyword::query()->firstOrFail();

        // Keyword Monitor is pure GSC (shows 2.4, has NO manual SERP form)
        $kwMonitor = $this->actingAs($admin)->get(route('keywords.index'));
        $kwMonitor->assertOk();
        $kwMonitor->assertSee('2.4');
        $kwMonitor->assertDontSee('Catat Posisi Manual');
        $kwMonitor->assertDontSee('Simpan Hasil Observasi Manual');

        // SERP Ranking is pure Manual Observation (shows 'Belum diperiksa', NEVER shows GSC average 2.4!)
        $serpPage = $this->actingAs($admin)->get(route('serp-ranking.index'));
        $serpPage->assertOk();
        $serpPage->assertSee('Belum diperiksa');
        $serpPage->assertDontSee('2.4');

        $serpDetail = $this->actingAs($admin)->get(route('serp-ranking.show', $keyword));
        $serpDetail->assertOk();
        $serpDetail->assertSee('Hasil Observasi Manual');
        $serpDetail->assertSee('Belum diperiksa');
        $serpDetail->assertDontSee('2.4');
    }
}
