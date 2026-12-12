<?php

namespace Tests\Unit;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\Article;
use App\Models\SerpRankSnapshot;
use App\Services\Serp\GoogleSearchUrlBuilder;
use App\Services\Serp\OrganicSerpRankingCalculator;
use App\Services\Serp\SerpRankFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SerpRankFormatterAndMatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_formats_organic_ranking_positions_pages_30_plus_incomplete_and_failed_strictly(): void
    {
        $cases = [
            [1, SerpCheckStatus::Found, '#1', 'Halaman 1', '1', 'page_1'],
            [10, SerpCheckStatus::Found, '#10', 'Halaman 1', '1', 'page_1'],
            [11, SerpCheckStatus::Found, '#11', 'Halaman 2', '2', 'page_2'],
            [20, SerpCheckStatus::Found, '#20', 'Halaman 2', '2', 'page_2'],
            [21, SerpCheckStatus::Found, '#21', 'Halaman 3', '3', 'page_3'],
            [30, SerpCheckStatus::Found, '#30', 'Halaman 3', '3', 'page_3'],
        ];

        foreach ($cases as [$rank, $status, $expectedDisplay, $expectedPage, $expectedShort, $expectedBucket]) {
            $formatted = SerpRankFormatter::format($rank, $status, 30);
            $this->assertSame($expectedDisplay, $formatted['rank_display']);
            $this->assertSame($expectedPage, $formatted['page_label']);
            $this->assertSame($expectedShort, $formatted['page_short']);
            $this->assertSame($expectedBucket, $formatted['page_bucket']);
            $this->assertStringNotContainsString('.', $formatted['rank_display']);
        }

        // Not found after 30 organic results checked -> 30+ (never #31)
        $notFound = SerpRankFormatter::format(null, SerpCheckStatus::NotFoundWithinLimit, 30);
        $this->assertSame('30+', $notFound['rank_display']);
        $this->assertSame('30+', $notFound['page_short']);
        $this->assertSame('not_found_within_limit', $notFound['status_code']);

        // Incomplete check -> Belum diperiksa lengkap (NEVER 30+)
        $incomplete = SerpRankFormatter::format(null, SerpCheckStatus::IncompleteCheck, 30);
        $this->assertSame('Belum diperiksa lengkap', $incomplete['page_label']);
        $this->assertNotSame('30+', $incomplete['rank_display']);
        $this->assertSame('—', $incomplete['page_short']);

        // Failed check -> Gagal diperiksa (NEVER 30+)
        $failed = SerpRankFormatter::format(null, SerpCheckStatus::Failed, 30);
        $this->assertSame('Gagal diperiksa', $failed['page_label']);
        $this->assertNotSame('30+', $failed['rank_display']);

        // Combined Desktop / Mobile page display (never averaged)
        $d1 = SerpRankFormatter::format(3, SerpCheckStatus::Found);
        $m1 = SerpRankFormatter::format(5, SerpCheckStatus::Found);
        $m2 = SerpRankFormatter::format(11, SerpCheckStatus::Found);
        $d30 = SerpRankFormatter::format(null, SerpCheckStatus::NotFoundWithinLimit);

        $this->assertSame('1', SerpRankFormatter::formatCombinedPageLabel($d1, $m1));
        $this->assertSame('1 / 2', SerpRankFormatter::formatCombinedPageLabel($d1, $m2));
        $this->assertSame('30+ / 1', SerpRankFormatter::formatCombinedPageLabel($d30, $m1));
    }

    public function test_organic_calculator_excludes_sponsored_ads_and_non_organic_blocks_without_shifting_ranks(): void
    {
        $articleBest = Article::factory()->create([
            'url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'normalized_url' => 'https://asatechid.com/jasa-pasang-cctv',
            'title' => 'Jasa Pasang CCTV Profesional',
        ]);
        $articleCanonical = Article::factory()->create([
            'url' => 'https://asatechid.com/harga-cctv/',
            'normalized_url' => 'https://asatechid.com/harga-cctv',
            'title' => 'Daftar Harga CCTV',
        ]);

        $rawSerp = [
            // Multiple sponsored/ad blocks at the top MUST NOT be counted!
            ['type' => 'sponsored', 'is_sponsored' => true, 'url' => 'https://ad1.example/cctv', 'title' => 'Ad 1'],
            ['type' => 'ads', 'url' => 'https://ad2.example/cctv', 'title' => 'Ad 2'],
            ['type' => 'ai_overview', 'url' => 'https://ai.example', 'title' => 'AI Overview'],
            // Organic #1 (competitor)
            ['type' => 'organic', 'url' => 'https://competitor-a.example/cctv', 'title' => 'Competitor A'],
            // Non-organic blocks in between MUST NOT shift organic numbers!
            ['type' => 'people_also_ask', 'url' => 'https://paa.example', 'title' => 'PAA'],
            ['type' => 'local_pack', 'url' => 'https://maps.google.com/place', 'title' => 'Maps'],
            // Organic #2 (competitor)
            ['type' => 'organic', 'url' => 'https://competitor-b.example/cctv', 'title' => 'Competitor B'],
            // Organic #3 (company article — MUST be #3, NOT #8!)
            ['type' => 'organic', 'url' => 'https://asatechid.com/jasa-pasang-cctv/', 'title' => 'SERP Title'],
            // Another mid-page sponsored ad + video carousel MUST NOT shift organic #4!
            ['type' => 'sponsored_result', 'url' => 'https://ad3.example/cctv', 'title' => 'Mid Ad'],
            ['type' => 'video_carousel', 'url' => 'https://youtube.com/watch?v=123', 'title' => 'Video'],
            // Organic #4 (rich result with verified canonical URL for second company article)
            [
                'type' => 'organic_rich_result',
                'url' => 'https://asatechid.com/harga-cctv/?utm_source=serp',
                'canonical_url' => 'https://asatechid.com/harga-cctv/',
                'title' => 'Harga CCTV Rich Result',
            ],
        ];

        $calculator = app(OrganicSerpRankingCalculator::class);
        $result = $calculator->calculate(
            rawListings: $rawSerp,
            allowedHosts: ['asatechid.com'],
            targetUrl: 'https://asatechid.com/harga-cctv/',
            maxDepth: 30,
        );

        $this->assertSame(SerpCheckStatus::Found, $result['status']);
        $this->assertSame(4, $result['organic_checked_count']);
        $this->assertSame(3, $result['ads_excluded_count']);
        $this->assertSame(4, $result['non_organic_excluded_count']);
        $this->assertSame(3, $result['domain_best_rank']);
        $this->assertTrue($result['target_url_found']);
        $this->assertSame(4, $result['target_url_rank']); // Target URL gets its own #4, NOT Domain #3!
        $this->assertCount(2, $result['matched_articles']);
        $this->assertSame($articleBest->id, $result['matched_articles'][0]['article_id']);
        $this->assertSame(3, $result['matched_articles'][0]['organic_position']);
        $this->assertSame($articleCanonical->id, $result['matched_articles'][1]['article_id']);
        $this->assertSame(4, $result['matched_articles'][1]['organic_position']);

        // First organic listing stays #1 even when multiple ads appear above it
        $topOrganic = $calculator->calculate(
            rawListings: [
                ['type' => 'sponsored', 'url' => 'https://ad.example'],
                ['type' => 'iklan', 'url' => 'https://ad2.example'],
                ['type' => 'organic', 'url' => 'https://asatechid.com/jasa-pasang-cctv/'],
            ],
            allowedHosts: ['asatechid.com'],
        );
        $this->assertSame(1, $topOrganic['domain_best_rank']);

        // Incomplete check (< 30 organic checked and not found) -> IncompleteCheck (NEVER 30+!)
        $incomplete = $calculator->calculate(
            rawListings: [
                ['type' => 'organic', 'url' => 'https://other1.example'],
                ['type' => 'organic', 'url' => 'https://other2.example'],
            ],
            allowedHosts: ['asatechid.com'],
            maxDepth: 30,
            completedFullDepthCheck: false,
        );
        $this->assertSame(SerpCheckStatus::IncompleteCheck, $incomplete['status']);

        // Full 30 organic checked and not found -> NotFoundWithinLimit (30+)
        $thirtyOthers = array_map(
            static fn (int $i): array => ['type' => 'organic', 'url' => "https://other{$i}.example/page"],
            range(1, 30)
        );
        $fullNotFound = $calculator->calculate(
            rawListings: $thirtyOthers,
            allowedHosts: ['asatechid.com'],
            maxDepth: 30,
            completedFullDepthCheck: true,
        );
        $this->assertSame(SerpCheckStatus::NotFoundWithinLimit, $fullNotFound['status']);
        $this->assertSame(30, $fullNotFound['organic_checked_count']);
    }

    public function test_google_search_url_builder_and_same_config_comparison(): void
    {
        $url = GoogleSearchUrlBuilder::build('jasa pasang cctv & alarm', 'ID', 'id');

        $this->assertStringStartsWith('https://www.google.com/search?', $url);
        $this->assertStringContainsString('q=jasa%20pasang%20cctv%20%26%20alarm', $url);
        $this->assertStringContainsString('gl=id', $url);
        $this->assertStringContainsString('hl=id', $url);

        $prevDesktop = new SerpRankSnapshot([
            'tracking_configuration_id' => 10,
            'device' => SerpDevice::Desktop,
            'country_code' => 'ID',
            'language_code' => 'id',
            'source_type' => SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION,
            'status' => SerpCheckStatus::Found,
            'domain_rank' => 9,
        ]);

        $currDesktopUp = new SerpRankSnapshot([
            'tracking_configuration_id' => 10,
            'device' => SerpDevice::Desktop,
            'country_code' => 'ID',
            'language_code' => 'id',
            'source_type' => SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION,
            'status' => SerpCheckStatus::Found,
            'domain_rank' => 4,
        ]);

        $this->assertSame('Naik 5', SerpRankFormatter::compareSnapshots($currDesktopUp, $prevDesktop)['label']);
        $this->assertSame('Naik 3 posisi', SerpRankFormatter::compareSameArticleUrl(5, 8)['label']);
        $this->assertSame('Perbandingan belum dapat dilakukan', SerpRankFormatter::compareSameArticleUrl(null, 8)['label']);
    }
}
