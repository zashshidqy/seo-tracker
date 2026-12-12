<?php

namespace Tests\Unit;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\Article;
use App\Models\SerpRankSnapshot;
use App\Services\Serp\SerpOrganicResult;
use App\Services\Serp\SerpRankFormatter;
use App\Services\Serp\SerpResultMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SerpRankFormatterAndMatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_formats_integer_serp_positions_boundaries_and_statuses_without_decimals(): void
    {
        $cases = [
            [1, SerpCheckStatus::Found, '#1', 'Halaman 1', 'page_1'],
            [10, SerpCheckStatus::Found, '#10', 'Halaman 1', 'page_1'],
            [11, SerpCheckStatus::Found, '#11', 'Halaman 2', 'page_2'],
            [20, SerpCheckStatus::Found, '#20', 'Halaman 2', 'page_2'],
            [21, SerpCheckStatus::Found, '#21', 'Halaman 3', 'page_3'],
            [30, SerpCheckStatus::Found, '#30', 'Halaman 3', 'page_3'],
            [31, SerpCheckStatus::Found, '30+', '30+', '30_plus'],
        ];

        foreach ($cases as [$rank, $status, $expectedDisplay, $expectedPage, $expectedBucket]) {
            $formatted = SerpRankFormatter::format($rank, $status, 30);
            $this->assertSame($expectedDisplay, $formatted['rank_display']);
            $this->assertSame($expectedPage, $formatted['page_label']);
            $this->assertSame($expectedBucket, $formatted['page_bucket']);
            $this->assertStringNotContainsString('.', $formatted['rank_display']);
        }

        $notFound = SerpRankFormatter::format(null, SerpCheckStatus::NotFoundWithinLimit, 30);
        $this->assertSame('Tidak ditemukan', $notFound['rank_display']);
        $this->assertSame('Tidak ditemukan dalam 30 hasil organik', $notFound['detail_note']);
        $this->assertSame('not_found_within_limit', $notFound['status_code']);

        // Failed request must NEVER be classified as 30+ or not found
        $failed = SerpRankFormatter::format(null, SerpCheckStatus::Failed, 30);
        $this->assertSame('failed', $failed['status_code']);
        $this->assertSame('Gagal diperiksa', $failed['status_label']);
        $this->assertNotSame('30+', $failed['rank_display']);
        $this->assertNotSame('Tidak ditemukan', $failed['rank_display']);

        $unconfigured = SerpRankFormatter::format(null, SerpCheckStatus::ProviderUnconfigured, 30);
        $this->assertSame('Provider belum dikonfigurasi', $unconfigured['status_label']);
    }

    public function test_compares_snapshots_only_within_identical_configuration_and_compares_devices_without_averaging(): void
    {
        $prevDesktop = new SerpRankSnapshot([
            'tracking_configuration_id' => 10,
            'device' => SerpDevice::Desktop,
            'country_code' => 'ID',
            'language_code' => 'id',
            'status' => SerpCheckStatus::Found,
            'domain_rank' => 9,
        ]);

        $currDesktopUp = new SerpRankSnapshot([
            'tracking_configuration_id' => 10,
            'device' => SerpDevice::Desktop,
            'country_code' => 'ID',
            'language_code' => 'id',
            'status' => SerpCheckStatus::Found,
            'domain_rank' => 4,
        ]);

        $up = SerpRankFormatter::compareSnapshots($currDesktopUp, $prevDesktop);
        $this->assertSame('up', $up['status']);
        $this->assertSame(5, $up['delta']);
        $this->assertSame('Naik 5', $up['label']);

        $currDesktopDown = new SerpRankSnapshot([
            'tracking_configuration_id' => 10,
            'device' => SerpDevice::Desktop,
            'country_code' => 'ID',
            'language_code' => 'id',
            'status' => SerpCheckStatus::Found,
            'domain_rank' => 14,
        ]);
        $down = SerpRankFormatter::compareSnapshots($currDesktopDown, $prevDesktop);
        $this->assertSame('down', $down['status']);
        $this->assertSame(-5, $down['delta']);

        // Never compare across different devices (Desktop vs Mobile)
        $mobileSnap = new SerpRankSnapshot([
            'tracking_configuration_id' => 11,
            'device' => SerpDevice::Mobile,
            'country_code' => 'ID',
            'language_code' => 'id',
            'status' => SerpCheckStatus::Found,
            'domain_rank' => 7,
        ]);
        $mismatch = SerpRankFormatter::compareSnapshots($mobileSnap, $prevDesktop);
        $this->assertSame('new', $mismatch['status']);
        $this->assertNull($mismatch['delta']);

        // Desktop vs Mobile side-by-side comparison without averaging
        $deviceCompare = SerpRankFormatter::compareDesktopVsMobile($currDesktopUp, $mobileSnap);
        $this->assertSame('desktop_better', $deviceCompare['status']);
        $this->assertSame(3, $deviceCompare['gap']);
        $this->assertSame('Desktop unggul 3 posisi', $deviceCompare['label']);
    }

    public function test_result_matcher_finds_all_company_urls_distinguishes_domain_vs_target_and_enforces_depth_30(): void
    {
        $articleBest = Article::factory()->create([
            'url' => 'https://asatechid.com/jasa-pasang-cctv/',
            'normalized_url' => 'https://asatechid.com/jasa-pasang-cctv',
            'title' => 'Jasa Pasang CCTV Profesional',
        ]);
        $articleTarget = Article::factory()->create([
            'url' => 'https://asatechid.com/harga-pasang-cctv/',
            'normalized_url' => 'https://asatechid.com/harga-pasang-cctv',
            'title' => 'Daftar Harga Pasang CCTV',
        ]);

        $results = [
            new SerpOrganicResult(1, 'https://competitor.example/cctv', 'Competitor 1'),
            new SerpOrganicResult(3, 'https://asatechid.com/jasa-pasang-cctv/', 'SERP Title Best'),
            new SerpOrganicResult(12, 'https://asatechid.com/harga-pasang-cctv/', 'SERP Title Target'),
            // Position 31 must NEVER be returned as #31 when depth is 30
            new SerpOrganicResult(31, 'https://asatechid.com/beyond-depth/', 'Beyond Depth'),
        ];

        $matcher = app(SerpResultMatcher::class);
        $matched = $matcher->match(
            organicResults: $results,
            depth: 30,
            targetUrl: 'https://asatechid.com/harga-pasang-cctv',
            overrideAllowedHosts: ['asatechid.com'],
        );

        $this->assertSame(SerpCheckStatus::Found, $matched['status']);
        $this->assertSame(3, $matched['domain_rank']);
        $this->assertSame($articleBest->id, $matched['best_article_id']);
        // Target URL rank MUST be 12, never replaced with Domain Rank (3)
        $this->assertTrue($matched['target_url_found']);
        $this->assertSame(12, $matched['target_url_rank']);
        $this->assertCount(2, $matched['matched_urls']);
        $this->assertTrue($matched['matched_urls'][0]['is_best']);
        $this->assertFalse($matched['matched_urls'][0]['is_target']);
        $this->assertFalse($matched['matched_urls'][1]['is_best']);
        $this->assertTrue($matched['matched_urls'][1]['is_target']);
        $this->assertSame($articleTarget->id, $matched['matched_urls'][1]['article_id']);

        // Position 31 alone must result in not_found_within_limit when depth is 30
        $beyondOnly = $matcher->match(
            organicResults: [new SerpOrganicResult(31, 'https://asatechid.com/beyond-depth/', 'Beyond Depth')],
            depth: 30,
            targetUrl: null,
            overrideAllowedHosts: ['asatechid.com'],
        );
        $this->assertSame(SerpCheckStatus::NotFoundWithinLimit, $beyondOnly['status']);
        $this->assertNull($beyondOnly['domain_rank']);
    }
}
