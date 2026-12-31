<?php

namespace Tests\Feature;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\ManagedKeyword;
use App\Models\SerpRankSnapshot;
use App\Models\User;
use App\Services\Ranking\RankingCheckResult;
use App\Services\Ranking\RankingProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RankingMonitorBetaTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_staff_can_manage_keywords_with_separate_desktop_and_mobile_tracking(): void
    {
        $staff = User::factory()->create([
            'role' => UserRole::SeoStaff,
            'is_active' => true,
        ]);

        $article = Article::factory()->create([
            'title' => 'Jasa Pemasangan CCTV Bandung',
            'normalized_url' => 'https://asatechid.com/jasa-pemasangan-cctv-bandung',
            'wp_post_type' => 'post',
            'wp_post_status' => 'publish',
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->post(route('ranking-monitor.keywords.store'), [
                'keyword' => 'jasa pemasangan cctv bandung',
                'article_id' => $article->id,
                'notes' => 'Prioritas kuartal ini',
            ])
            ->assertRedirect();

        $keyword = ManagedKeyword::query()->where('keyword', 'jasa pemasangan cctv bandung')->firstOrFail();
        $this->assertSame($article->id, $keyword->article_id);
        $this->assertSame('ID', $keyword->country_code);
        $this->assertSame('Indonesia (Nationwide)', $keyword->location_name);
        $this->assertSame(2, $keyword->trackingConfigurations()->count());

        // Default unconfigured provider records honest failed status (NEVER 30+ or dummy rank).
        $this->actingAs($staff)
            ->post(route('ranking-monitor.keywords.check', $keyword), [
                'device' => 'desktop',
                'redirect' => 'show',
            ])
            ->assertRedirect(route('ranking-monitor.show', $keyword));

        $desktopSnap = SerpRankSnapshot::query()
            ->where('managed_keyword_id', $keyword->id)
            ->where('device', SerpDevice::Desktop->value)
            ->firstOrFail();

        $this->assertSame(SerpCheckStatus::Failed, $desktopSnap->status);
        $this->assertNull($desktopSnap->domain_rank);
        $this->assertSame('PROVIDER_NOT_CONFIGURED', $desktopSnap->error_code);

        // Mobile remains completely untouched when only Desktop was checked.
        $this->assertSame(
            0,
            SerpRankSnapshot::query()
                ->where('managed_keyword_id', $keyword->id)
                ->where('device', SerpDevice::Mobile->value)
                ->count()
        );

        // Update & soft-delete preserve historical snapshots.
        $this->actingAs($staff)
            ->put(route('ranking-monitor.keywords.update', $keyword), [
                'keyword' => 'pasang cctv bandung',
                'article_id' => $article->id,
            ])
            ->assertRedirect(route('ranking-monitor.show', $keyword));

        $this->assertSame('pasang cctv bandung', $keyword->fresh()->keyword);

        $this->actingAs($staff)
            ->delete(route('ranking-monitor.keywords.destroy', $keyword))
            ->assertRedirect(route('ranking-monitor.index'));

        $this->assertSoftDeleted('managed_keywords', ['id' => $keyword->id]);
        $this->assertDatabaseHas('serp_rank_snapshots', ['id' => $desktopSnap->id]);
    }

    public function test_organic_serp_rank_and_gsc_average_position_are_strictly_separated(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $article = Article::factory()->create([
            'title' => 'Panduan Firewall Kantor',
            'normalized_url' => 'https://asatechid.com/panduan-firewall-kantor',
            'wp_post_type' => 'post',
            'wp_post_status' => 'publish',
            'is_active' => true,
        ]);

        // Bind a fake configured provider returning different Desktop (#3) and Mobile (#14) organic ranks.
        $this->app->bind(RankingProviderInterface::class, static fn () => new class implements RankingProviderInterface
        {
            public function providerKey(): string
            {
                return 'test_serp_provider';
            }

            public function providerLabel(): string
            {
                return 'Test Official SERP Provider';
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function costNotice(): string
            {
                return 'Test provider.';
            }

            public function checkKeyword(ManagedKeyword $keyword, SerpDevice $device): RankingCheckResult
            {
                return new RankingCheckResult(
                    status: SerpCheckStatus::Found,
                    provider: $this->providerKey(),
                    organicRank: $device === SerpDevice::Desktop ? 5 : 14,
                    foundUrl: 'https://asatechid.com/panduan-firewall-kantor',
                    foundTitle: 'Panduan Firewall Kantor',
                    matchedUrls: [[
                        'position' => $device === SerpDevice::Desktop ? 5 : 14,
                        'url' => 'https://asatechid.com/panduan-firewall-kantor',
                        'title' => 'Panduan Firewall Kantor',
                    ]],
                    totalOrganicResultsChecked: 30,
                );
            }
        });

        $this->actingAs($admin)->post(route('ranking-monitor.keywords.store'), [
            'keyword' => 'firewall kantor',
            'article_id' => $article->id,
        ]);

        $keyword = ManagedKeyword::query()->where('keyword', 'firewall kantor')->firstOrFail();

        // Add separate GSC query-level Average Position (e.g. 10.70 — decimal, NEVER rounded to exact rank).
        $connection = GscConnection::factory()->create([
            'property_url' => 'https://asatechid.com/',
        ]);
        $syncRun = GscSyncRun::factory()->create([
            'connection_id' => $connection->id,
            'property_url' => 'https://asatechid.com/',
        ]);
        GscPerformanceRow::query()->create([
            'connection_id' => $connection->id,
            'sync_run_id' => $syncRun->id,
            'property_url' => 'https://asatechid.com/',
            'report_type' => 'web',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-20',
            'dimension_schema' => ['query'],
            'dimensions' => ['query' => 'firewall kantor'],
            'clicks' => 24,
            'impressions' => 310,
            'ctr' => 0.0774,
            'position' => 10.7,
        ]);

        $this->actingAs($admin)->post(route('ranking-monitor.keywords.check', $keyword), ['device' => 'desktop']);
        $this->actingAs($admin)->post(route('ranking-monitor.keywords.check', $keyword), ['device' => 'mobile']);

        // Desktop tab shows #5 (Halaman 1) AND separate GSC Average Position 10.70.
        $this->actingAs($admin)
            ->get(route('ranking-monitor.index', ['device' => 'desktop']))
            ->assertOk()
            ->assertSee('#5')
            ->assertSee('Halaman 1')
            ->assertSee('Avg Pos: 10.70')
            ->assertDontSee('#14');

        // Mobile tab shows #14 (Halaman 2) strictly separate from Desktop.
        $this->actingAs($admin)
            ->get(route('ranking-monitor.index', ['device' => 'mobile']))
            ->assertOk()
            ->assertSee('#14')
            ->assertSee('Halaman 2')
            ->assertSee('Avg Pos: 10.70')
            ->assertDontSee('#5');

        // Detail page displays Desktop #5, Mobile #14, and GSC 10.70 side-by-side without merging.
        $this->actingAs($admin)
            ->get(route('ranking-monitor.show', $keyword))
            ->assertOk()
            ->assertSee('#5')
            ->assertSee('#14')
            ->assertSee('10.70');
    }

    public function test_admin_can_disable_and_reenable_ranking_beta_without_losing_data(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $management = User::factory()->create([
            'role' => UserRole::Management,
            'is_active' => true,
        ]);

        // Management has read-only access when enabled (cannot create keywords).
        $this->actingAs($management)->get(route('ranking-monitor.index'))->assertOk();
        $this->actingAs($management)
            ->post(route('ranking-monitor.keywords.store'), ['keyword' => 'unauthorized'])
            ->assertForbidden();

        // Admin creates a keyword first.
        $this->actingAs($admin)->post(route('ranking-monitor.keywords.store'), [
            'keyword' => 'network security bandung',
        ]);
        $keyword = ManagedKeyword::query()->where('keyword', 'network security bandung')->firstOrFail();

        // Admin disables Ranking Monitor Beta via Settings.
        $this->actingAs($admin)
            ->put(route('settings.ranking-beta.update'), ['ranking_beta_enabled' => '0'])
            ->assertRedirect(route('settings.edit'));

        // Routes now return 404 and sidebar hides Ranking Monitor.
        $this->actingAs($admin)->get(route('ranking-monitor.index'))->assertNotFound();
        $this->actingAs($management)->get(route('ranking-monitor.index'))->assertNotFound();
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Ranking Monitor');

        // Historical data is completely preserved in database.
        $this->assertDatabaseHas('managed_keywords', ['id' => $keyword->id, 'keyword' => 'network security bandung']);

        // Admin re-enables Ranking Monitor Beta -> keyword is immediately accessible again.
        $this->actingAs($admin)
            ->put(route('settings.ranking-beta.update'), ['ranking_beta_enabled' => '1'])
            ->assertRedirect(route('settings.edit'));

        $this->actingAs($admin)
            ->get(route('ranking-monitor.index'))
            ->assertOk()
            ->assertSee('network security bandung');
    }

    public function test_article_first_workflow_enforces_exact_target_url_matching_and_honest_error_states(): void
    {
        $staff = User::factory()->create([
            'role' => UserRole::SeoStaff,
            'is_active' => true,
        ]);

        $targetArticle = Article::factory()->create([
            'title' => 'Panduan Memilih Kunci Kartu Hotel',
            'url' => 'https://asatechid.com/panduan-kunci-kartu-hotel',
            'normalized_url' => 'https://asatechid.com/panduan-kunci-kartu-hotel',
            'focus_keyword' => 'kunci kartu hotel',
            'wp_post_type' => 'post',
            'wp_post_status' => 'publish',
            'is_active' => true,
        ]);

        // Provider returns Desktop (#8 with ads excluded + UTM param) and Mobile (another domain URL only -> NOT FOUND in 100 results!).
        $this->app->bind(RankingProviderInterface::class, static fn () => new class implements RankingProviderInterface
        {
            public function providerKey(): string
            {
                return 'verified_serp_test';
            }

            public function providerLabel(): string
            {
                return 'Verified Test SERP';
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function costNotice(): string
            {
                return 'Test';
            }

            public function checkKeyword(ManagedKeyword $keyword, SerpDevice $device): RankingCheckResult
            {
                if ($device === SerpDevice::Desktop) {
                    return new RankingCheckResult(
                        status: SerpCheckStatus::Found,
                        provider: $this->providerKey(),
                        rawItems: [
                            ['type' => 'ad', 'url' => 'https://asatechid.com/panduan-kunci-kartu-hotel'],
                            ['type' => 'organic', 'url' => 'https://comp1.example/a'],
                            ['type' => 'organic', 'url' => 'https://asatechid.com/panduan-kunci-kartu-hotel/?utm_source=google'],
                        ],
                        checkedLimit: 30,
                    );
                }

                return new RankingCheckResult(
                    status: SerpCheckStatus::Found,
                    provider: $this->providerKey(),
                    rawItems: [
                        ['type' => 'organic', 'url' => 'https://asatechid.com/artikel-berbeda-lainnya'],
                        ['type' => 'organic', 'url' => 'https://comp2.example/b'],
                    ],
                    checkedLimit: 100,
                );
            }
        });

        $this->actingAs($staff)
            ->post(route('ranking-monitor.check-article'), [
                'article_id' => $targetArticle->id,
                'keyword' => 'kunci kartu hotel',
                'device_scope' => 'both',
            ])
            ->assertRedirect();

        $kw = ManagedKeyword::query()->where('keyword', 'kunci kartu hotel')->firstOrFail();

        $desktopSnap = SerpRankSnapshot::query()
            ->where('managed_keyword_id', $kw->id)
            ->where('device', SerpDevice::Desktop->value)
            ->firstOrFail();
        $mobileSnap = SerpRankSnapshot::query()
            ->where('managed_keyword_id', $kw->id)
            ->where('device', SerpDevice::Mobile->value)
            ->firstOrFail();

        // Desktop matched exact target article at organic #2 (ad excluded).
        $this->assertSame(SerpCheckStatus::Found, $desktopSnap->status);
        $this->assertSame(2, $desktopSnap->target_url_rank);
        $this->assertTrue($desktopSnap->target_url_found);

        // Mobile only had a DIFFERENT article from asatechid.com -> target article is strictly NotFoundWithinLimit!
        $this->assertSame(SerpCheckStatus::NotFoundWithinLimit, $mobileSnap->status);
        $this->assertNull($mobileSnap->target_url_rank);
        $this->assertFalse($mobileSnap->target_url_found);

        // Verify rate-limit & timeout failures are never classified as NotFoundWithinLimit.
        $this->app->bind(RankingProviderInterface::class, static fn () => new class implements RankingProviderInterface
        {
            public function providerKey(): string
            {
                return 'verified_serp_test';
            }

            public function providerLabel(): string
            {
                return 'Verified Test SERP';
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function costNotice(): string
            {
                return 'Test';
            }

            public function checkKeyword(ManagedKeyword $keyword, SerpDevice $device): RankingCheckResult
            {
                return new RankingCheckResult(
                    status: SerpCheckStatus::Failed,
                    provider: $this->providerKey(),
                    errorCode: $device === SerpDevice::Desktop ? 'RATE_LIMITED' : 'TIMEOUT',
                    errorMessage: 'Simulated provider limit/timeout.',
                );
            }
        });

        $this->actingAs($staff)->post(route('ranking-monitor.keywords.check', $kw), ['device' => 'desktop']);
        $this->actingAs($staff)->post(route('ranking-monitor.keywords.check', $kw), ['device' => 'mobile']);

        $this->actingAs($staff)
            ->get(route('ranking-monitor.show', $kw))
            ->assertOk()
            ->assertSee('Rate Limit Tercapai')
            ->assertSee('Request Timeout');
    }
}
