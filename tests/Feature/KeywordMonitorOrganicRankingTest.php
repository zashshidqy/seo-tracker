<?php

namespace Tests\Feature;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\KeywordDailyMetric;
use App\Models\KeywordPageMetric;
use App\Models\ManagedKeyword;
use App\Models\SerpRankSnapshot;
use App\Models\User;
use App\Services\KeywordMonitor\KeywordMonitorQueryService;
use App\Services\Serp\ManagedKeywordService;
use App\Services\Serp\ManualSerpCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeywordMonitorOrganicRankingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private GscConnection $connection;

    private string $propertyHash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);

        config([
            'seo.allowed_hosts' => ['asatechid.com'],
        ]);

        $this->connection = GscConnection::query()->create([
            'user_id' => $this->admin->id,
            'property_url' => 'https://asatechid.com/',
            'encrypted_token' => ['access_token' => 'fake', 'refresh_token' => 'fake'],
            'token_expires_at' => now()->addHour(),
            'connected_at' => now(),
        ]);

        $this->propertyHash = GscPerformanceRow::hashProperty('https://asatechid.com/');
    }

    private function seedGscQuery(string $query, int $clicks, int $impressions, ?float $avgPosition, string $date = '2026-12-10'): string
    {
        $hash = KeywordDailyMetric::hashQuery($query);
        KeywordDailyMetric::query()->create([
            'connection_id' => $this->connection->id,
            'property_hash' => $this->propertyHash,
            'search_type' => 'web',
            'query' => $query,
            'query_hash' => $hash,
            'data_date' => $date,
            'clicks' => $clicks,
            'impressions' => $impressions,
            'ctr' => $impressions > 0 ? $clicks / $impressions : 0.0,
            'avg_position' => $avgPosition,
        ]);

        return $hash;
    }

    private function createManagedKeyword(string $keyword, ?string $targetUrl = null): ManagedKeyword
    {
        return app(ManagedKeywordService::class)->create([
            'keyword' => $keyword,
            'target_url' => $targetUrl,
            'is_active' => true,
            'track_desktop' => true,
            'track_mobile' => true,
        ], $this->admin);
    }

    /**
     * @param  array<int, array{position: int, url: string, title?: string}>  $results
     */
    private function recordCheck(
        ManagedKeyword $keyword,
        SerpDevice $device,
        SerpCheckStatus $status,
        array $results = [],
        ?string $notes = null,
        ?string $checkedAt = null,
    ): SerpRankSnapshot {
        return app(ManualSerpCheckService::class)->record(
            keyword: $keyword,
            data: array_filter([
                'device' => $device->value,
                'status' => $status->value,
                'results' => $results,
                'notes' => $notes,
                'checked_at' => $checkedAt,
            ], static fn (mixed $v): bool => $v !== null),
            actor: $this->admin,
        );
    }

    public function test_rank_and_page_boundaries_from_1_to_30_plus_unchecked_failed_and_untracked(): void
    {
        $article = Article::factory()->create([
            'created_by' => $this->admin->id,
            'title' => 'Panduan Akses Kontrol Asatech',
            'url' => 'https://asatechid.com/panduan-akses-kontrol/',
            'normalized_url' => 'https://asatechid.com/panduan-akses-kontrol',
        ]);

        $rankCases = [
            ['kw rank 1', 1, '#1', 'Halaman 1', 'page_1'],
            ['kw rank 10', 10, '#10', 'Halaman 1', 'page_1'],
            ['kw rank 11', 11, '#11', 'Halaman 2', 'page_2'],
            ['kw rank 20', 20, '#20', 'Halaman 2', 'page_2'],
            ['kw rank 21', 21, '#21', 'Halaman 3', 'page_3'],
            ['kw rank 30', 30, '#30', 'Halaman 3', 'page_3'],
        ];

        foreach ($rankCases as [$kwText, $pos]) {
            $this->seedGscQuery($kwText, 10, 100, 58.6);
            $mk = $this->createManagedKeyword($kwText);
            $this->recordCheck(
                keyword: $mk,
                device: SerpDevice::Desktop,
                status: SerpCheckStatus::Found,
                results: [['url' => $article->url, 'position' => $pos]],
            );
        }

        // Not found after 30 organic results -> 30+ and 3+ / Di luar 3 halaman pertama
        $this->seedGscQuery('kw not found 30', 1, 50, 1.4);
        $mkNotFound = $this->createManagedKeyword('kw not found 30');
        $this->recordCheck($mkNotFound, SerpDevice::Desktop, SerpCheckStatus::NotFoundWithinLimit);

        // Tracked but never checked -> Belum Diperiksa (NEVER 30+, NEVER 10.7)
        $this->seedGscQuery('kw unchecked', 3, 60, 10.7);
        $this->createManagedKeyword('kw unchecked');

        // Failed check -> Gagal Diperiksa (NEVER 30+, NEVER 1.4)
        $this->seedGscQuery('kw failed', 2, 40, 1.4);
        $mkFailed = $this->createManagedKeyword('kw failed');
        $this->recordCheck($mkFailed, SerpDevice::Desktop, SerpCheckStatus::Failed, [], notes: 'Koneksi terputus');

        // Untracked GSC keyword -> Belum Dilacak (NEVER 1.4 or Sekitar #1)
        $this->seedGscQuery('kw untracked', 5, 90, 1.4);

        $overview = app(KeywordMonitorQueryService::class)->getOverview(
            connection: $this->connection,
            perPage: 50,
            device: SerpDevice::Desktop,
        );

        $byQuery = collect($overview['keywords']->items())->keyBy('query');

        foreach ($rankCases as [$kwText, $pos, $expectedRank, $expectedPage, $expectedBucket]) {
            $row = $byQuery->get($kwText);
            $this->assertNotNull($row);
            $this->assertSame($pos, $row['serp']['rank']);
            $this->assertSame($expectedRank, $row['serp']['rank_display']);
            $this->assertSame($expectedPage, $row['serp']['page_label']);
            $this->assertSame($expectedBucket, $row['serp']['page_bucket']);
        }

        // 30+ verified after 30 organic results
        $nf = $byQuery->get('kw not found 30')['serp'];
        $this->assertSame('not_found_within_limit', $nf['status']);
        $this->assertSame('30+', $nf['rank_display']);
        $this->assertSame('3+ / Di luar 3 halaman pertama', $nf['page_label']);
        $this->assertStringNotContainsString('Halaman 4', $nf['page_label']);

        // Belum Diperiksa
        $uc = $byQuery->get('kw unchecked')['serp'];
        $this->assertSame('unchecked', $uc['status']);
        $this->assertSame('Belum Diperiksa', $uc['rank_display']);
        $this->assertSame('—', $uc['page_label']);
        $this->assertNotSame('30+', $uc['rank_display']);

        // Gagal Diperiksa
        $fl = $byQuery->get('kw failed')['serp'];
        $this->assertSame('failed', $fl['status']);
        $this->assertSame('Gagal Diperiksa', $fl['rank_display']);
        $this->assertSame('—', $fl['page_label']);
        $this->assertNotSame('30+', $fl['rank_display']);

        // Belum Dilacak
        $ut = $byQuery->get('kw untracked')['serp'];
        $this->assertSame('untracked', $ut['status']);
        $this->assertFalse($ut['is_tracked']);
        $this->assertSame('Belum Dilacak', $ut['rank_display']);
        $this->assertSame('—', $ut['page_label']);

        // Rendered /keywords page MUST NEVER show GSC average position decimals (1.4, 10.7, 58.6)
        $response = $this->actingAs($this->admin)->get(route('keywords.index'));
        $response->assertOk()
            ->assertSee('Ranking Organik')
            ->assertSee('Halaman')
            ->assertSee('#1')
            ->assertSee('#10')
            ->assertSee('#11')
            ->assertSee('#20')
            ->assertSee('#21')
            ->assertSee('#30')
            ->assertSee('30+')
            ->assertSee('Di luar 3 halaman pertama')
            ->assertSee('Belum Diperiksa')
            ->assertSee('Gagal Diperiksa')
            ->assertSee('Belum Dilacak')
            ->assertSee('Tambahkan ke SERP Ranking')
            ->assertDontSee('1.4')
            ->assertDontSee('10.7')
            ->assertDontSee('58.6')
            ->assertDontSee('Sekitar #1');
    }

    public function test_desktop_and_mobile_separation_case_insensitive_matching_and_no_fuzzy_matching(): void
    {
        $articleA = Article::factory()->create([
            'created_by' => $this->admin->id,
            'title' => 'Jasa Pasang CCTV Bekasi',
            'url' => 'https://asatechid.com/cctv-bekasi/',
            'normalized_url' => 'https://asatechid.com/cctv-bekasi',
        ]);

        // GSC has mixed casing + extra spaces; ManagedKeyword has normalized form -> exact trimmed case-insensitive match
        $qExactHash = $this->seedGscQuery('  Jasa Pasang   CCTV  ', 20, 200, 1.4);
        // Slightly different keyword MUST NOT fuzzy-match!
        $this->seedGscQuery('jasa pasang cctv murah', 5, 80, 10.7);

        $mk = $this->createManagedKeyword('jasa pasang cctv');

        // Desktop checked at #3, Mobile checked at #14
        $this->recordCheck($mk, SerpDevice::Desktop, SerpCheckStatus::Found, [
            ['url' => $articleA->url, 'position' => 3],
        ]);

        $this->recordCheck($mk, SerpDevice::Mobile, SerpCheckStatus::Found, [
            ['url' => $articleA->url, 'position' => 14],
        ]);

        // Different country/language snapshot (US/en) MUST NEVER leak into Indonesia (ID/id)
        SerpRankSnapshot::query()->create([
            'managed_keyword_id' => $mk->id,
            'tracking_configuration_id' => $mk->configurationFor(SerpDevice::Desktop)->id,
            'recorded_by' => $this->admin->id,
            'snapshot_key' => 'us-en-snap',
            'provider' => 'manual',
            'source_type' => SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION,
            'country_code' => 'US',
            'location_name' => 'United States',
            'language_code' => 'en',
            'device' => SerpDevice::Desktop,
            'search_depth' => 30,
            'checked_at' => now()->addMinute(),
            'status' => SerpCheckStatus::Found,
            'domain_rank' => 1,
            'best_url' => $articleA->url,
            'total_organic_results_checked' => 30,
        ]);

        // Desktop view shows #3 (Halaman 1), NOT Mobile #14 and NOT US #1; similar keyword stays Belum Dilacak!
        $desktopOverview = app(KeywordMonitorQueryService::class)->getOverview($this->connection, device: SerpDevice::Desktop);
        $desktopRows = collect($desktopOverview['keywords']->items())->keyBy('query_hash');
        $this->assertSame('#3', $desktopRows->get($qExactHash)['serp']['rank_display']);
        $this->assertSame('Halaman 1', $desktopRows->get($qExactHash)['serp']['page_label']);

        $similarHash = KeywordDailyMetric::hashQuery('jasa pasang cctv murah');
        $this->assertSame('Belum Dilacak', $desktopRows->get($similarHash)['serp']['rank_display']);

        // Mobile view shows #14 (Halaman 2), NOT Desktop #3
        $mobileOverview = app(KeywordMonitorQueryService::class)->getOverview($this->connection, device: SerpDevice::Mobile);
        $mobileRows = collect($mobileOverview['keywords']->items())->keyBy('query_hash');
        $this->assertSame('#14', $mobileRows->get($qExactHash)['serp']['rank_display']);
        $this->assertSame('Halaman 2', $mobileRows->get($qExactHash)['serp']['page_label']);

        // HTTP device switcher on /keywords?device=mobile renders Mobile #14 and NOT Desktop #3
        $this->actingAs($this->admin)
            ->get(route('keywords.index', ['device' => 'mobile']))
            ->assertOk()
            ->assertSee('>#14<', false)
            ->assertSee('Halaman 2')
            ->assertDontSee('>#3<', false);

        // Prefilled 'Tambahkan ke SERP Ranking' link pre-populates create form
        $this->actingAs($this->admin)
            ->get(route('serp-ranking.create', ['keyword' => 'jasa pasang cctv murah']))
            ->assertOk()
            ->assertSee('jasa pasang cctv murah');
    }

    public function test_multiple_articles_per_keyword_single_article_across_keywords_stale_and_failed_snapshots(): void
    {
        $articleBest = Article::factory()->create([
            'created_by' => $this->admin->id,
            'title' => 'Artikel Terbaik Akses Pintu',
            'url' => 'https://asatechid.com/akses-pintu-utama/',
            'normalized_url' => 'https://asatechid.com/akses-pintu-utama',
        ]);
        $articleSecond = Article::factory()->create([
            'created_by' => $this->admin->id,
            'title' => 'Artikel Pendukung Akses Pintu',
            'url' => 'https://asatechid.com/akses-pintu-harga/',
            'normalized_url' => 'https://asatechid.com/akses-pintu-harga',
        ]);
        $articleOldSession = Article::factory()->create([
            'created_by' => $this->admin->id,
            'title' => 'Artikel Sesi Lama (Jangan Digabung)',
            'url' => 'https://asatechid.com/sesi-lama/',
            'normalized_url' => 'https://asatechid.com/sesi-lama',
        ]);

        // 1. One keyword with multiple articles in the SAME session + older session that must NOT be merged
        $multiHash = $this->seedGscQuery('access door lock', 40, 500, 1.4);
        KeywordPageMetric::query()->create([
            'connection_id' => $this->connection->id,
            'property_hash' => $this->propertyHash,
            'search_type' => 'web',
            'query' => 'access door lock',
            'query_hash' => $multiHash,
            'page_url' => $articleBest->url,
            'page_url_hash' => $articleBest->normalized_url_hash,
            'article_id' => $articleBest->id,
            'page_title' => $articleBest->title,
            'data_date' => '2026-12-10',
            'clicks' => 30,
            'impressions' => 400,
            'ctr' => 0.075,
            'avg_position' => 1.4,
        ]);

        $mkMulti = $this->createManagedKeyword('access door lock');
        // Older session found articleOldSession at #5
        $this->recordCheck($mkMulti, SerpDevice::Desktop, SerpCheckStatus::Found, [
            ['url' => $articleOldSession->url, 'position' => 5],
        ], checkedAt: now()->subDays(3)->toDateTimeString());

        // Latest valid session found articleBest (#2) and articleSecond (#15)
        $this->recordCheck($mkMulti, SerpDevice::Desktop, SerpCheckStatus::Found, [
            ['url' => $articleBest->url, 'position' => 2],
            ['url' => $articleSecond->url, 'position' => 15],
        ], checkedAt: now()->subHour()->toDateTimeString());

        // Subsequent FAILED attempt MUST NOT replace valid #2 or inject failed rank!
        $this->recordCheck($mkMulti, SerpDevice::Desktop, SerpCheckStatus::Failed, [], notes: 'Timeout sementara', checkedAt: now()->toDateTimeString());

        // 2. Same article (`articleBest`) ranking independently for a SECOND keyword at #19
        $secondKwHash = $this->seedGscQuery('mesin absensi akses pintu', 8, 120, 10.7);
        $mkSecond = $this->createManagedKeyword('mesin absensi akses pintu');
        $this->recordCheck($mkSecond, SerpDevice::Desktop, SerpCheckStatus::Found, [
            ['url' => $articleBest->url, 'position' => 19],
        ]);

        // 3. Stale snapshot (> 7 days old) -> keeps last valid #7 + flags 'Perlu Diperiksa Ulang'
        $staleHash = $this->seedGscQuery('fingerprint kantor', 6, 90, 58.6);
        $mkStale = $this->createManagedKeyword('fingerprint kantor');
        $this->recordCheck($mkStale, SerpDevice::Desktop, SerpCheckStatus::Found, [
            ['url' => $articleSecond->url, 'position' => 7],
        ], checkedAt: now()->subDays(12)->toDateTimeString());

        // 4. Legacy non-manual snapshot MUST NEVER be displayed as valid organic ranking!
        $legacyHash = $this->seedGscQuery('turnstile tripod', 4, 60, 1.4);
        $mkLegacy = $this->createManagedKeyword('turnstile tripod');
        SerpRankSnapshot::query()->create([
            'managed_keyword_id' => $mkLegacy->id,
            'tracking_configuration_id' => $mkLegacy->configurationFor(SerpDevice::Desktop)->id,
            'recorded_by' => $this->admin->id,
            'snapshot_key' => 'legacy-non-manual-snap',
            'provider' => 'legacy_api',
            'source_type' => 'api_legacy',
            'country_code' => 'ID',
            'location_name' => 'Indonesia (Nationwide)',
            'language_code' => 'id',
            'device' => SerpDevice::Desktop,
            'search_depth' => 30,
            'checked_at' => now(),
            'status' => SerpCheckStatus::Found,
            'domain_rank' => 1,
            'best_url' => $articleBest->url,
            'total_organic_results_checked' => 30,
        ]);

        $queryService = app(KeywordMonitorQueryService::class);
        $overview = $queryService->getOverview($this->connection, device: SerpDevice::Desktop);
        $rows = collect($overview['keywords']->items())->keyBy('query_hash');

        // Multi-article keyword keeps valid #2 (NOT overwritten by later failed check), does NOT merge old session!
        $multiSerp = $rows->get($multiHash)['serp'];
        $this->assertSame(2, $multiSerp['rank']);
        $this->assertSame('Halaman 1', $multiSerp['page_label']);
        $this->assertTrue($multiSerp['latest_attempt_failed']);
        $this->assertSame($articleBest->url, $multiSerp['best_article']['url']);
        $this->assertCount(2, $multiSerp['serp_articles']);
        $this->assertSame(2, $multiSerp['serp_articles'][0]['position']);
        $this->assertTrue($multiSerp['serp_articles'][0]['is_best']);
        $this->assertSame(15, $multiSerp['serp_articles'][1]['position']); // Keeps own #15, NOT copied #2!
        $this->assertFalse($multiSerp['serp_articles'][1]['is_best']);

        // Same article under second keyword gets independent #19 (Halaman 2)
        $secondSerp = $rows->get($secondKwHash)['serp'];
        $this->assertSame(19, $secondSerp['rank']);
        $this->assertSame('Halaman 2', $secondSerp['page_label']);
        $this->assertSame($articleBest->url, $secondSerp['best_article']['url']);

        // Stale snapshot retains #7 + flags Perlu Diperiksa Ulang
        $staleSerp = $rows->get($staleHash)['serp'];
        $this->assertSame(7, $staleSerp['rank']);
        $this->assertTrue($staleSerp['is_stale']);
        $this->assertSame('Perlu Diperiksa Ulang', $staleSerp['stale_label']);

        // Legacy non-manual snapshot ignored -> Belum Diperiksa
        $legacySerp = $rows->get($legacyHash)['serp'];
        $this->assertSame('unchecked', $legacySerp['status']);
        $this->assertSame('Belum Diperiksa', $legacySerp['rank_display']);

        // Detail page separates SERP Ranking & GSC Performance, shows both articles with individual ranks, excludes old session!
        $detailResponse = $this->actingAs($this->admin)->get(route('keywords.show', ['queryHash' => $multiHash, 'device' => 'desktop']));
        $detailResponse->assertOk()
            ->assertSee('Ranking Organik (Observasi SERP — Desktop)')
            ->assertSee('Data Performa Google Search Console')
            ->assertSee('#2')
            ->assertSee('#15')
            ->assertSee('Posisi Terbaik')
            ->assertSee('Artikel Terbaik Akses Pintu')
            ->assertSee('Artikel Pendukung Akses Pintu')
            ->assertSee('Percobaan Pemeriksaan Terakhir Gagal')
            ->assertDontSee('Artikel Sesi Lama (Jangan Digabung)')
            ->assertDontSee('1.4');

        // Stale filter on /keywords returns only stale keyword
        $staleFilter = $this->actingAs($this->admin)->get(route('keywords.index', ['device' => 'desktop', 'page_filter' => 'stale']));
        $staleFilter->assertOk()
            ->assertSee('fingerprint kantor')
            ->assertSee('Perlu Diperiksa Ulang')
            ->assertSee('#7')
            ->assertDontSee('access door lock');
    }
}
