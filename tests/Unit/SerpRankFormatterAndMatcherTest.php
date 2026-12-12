<?php

namespace Tests\Unit;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\SerpRankSnapshot;
use App\Services\Serp\GoogleSearchUrlBuilder;
use App\Services\Serp\SerpRankFormatter;
use Tests\TestCase;

class SerpRankFormatterAndMatcherTest extends TestCase
{
    public function test_formats_integer_manual_serp_positions_boundaries_and_statuses(): void
    {
        $cases = [
            [1, SerpCheckStatus::Found, '#1', 'Halaman 1', 'page_1'],
            [10, SerpCheckStatus::Found, '#10', 'Halaman 1', 'page_1'],
            [11, SerpCheckStatus::Found, '#11', 'Halaman 2', 'page_2'],
            [20, SerpCheckStatus::Found, '#20', 'Halaman 2', 'page_2'],
            [21, SerpCheckStatus::Found, '#21', 'Halaman 3', 'page_3'],
            [30, SerpCheckStatus::Found, '#30', 'Halaman 3', 'page_3'],
        ];

        foreach ($cases as [$rank, $status, $expectedDisplay, $expectedPage, $expectedBucket]) {
            $formatted = SerpRankFormatter::format($rank, $status, 30);
            $this->assertSame($expectedDisplay, $formatted['rank_display']);
            $this->assertSame($expectedPage, $formatted['page_label']);
            $this->assertSame($expectedBucket, $formatted['page_bucket']);
            $this->assertStringNotContainsString('.', $formatted['rank_display']);
        }

        // Beyond 30 is never displayed as #31
        $beyond = SerpRankFormatter::format(31, SerpCheckStatus::Found, 30);
        $this->assertSame('Tidak ditemukan', $beyond['rank_display']);
        $this->assertSame('not_found_within_limit', $beyond['status_code']);

        $notFound = SerpRankFormatter::format(null, SerpCheckStatus::NotFoundWithinLimit, 30);
        $this->assertSame('Tidak ditemukan', $notFound['rank_display']);
        $this->assertSame('Tidak ditemukan dalam 30 hasil', $notFound['detail_note']);

        $unchecked = SerpRankFormatter::format(null, null, 30);
        $this->assertSame('Belum diperiksa', $unchecked['rank_display']);
        $this->assertSame('unchecked', $unchecked['status_code']);
    }

    public function test_google_search_url_builder_encodes_query_and_indonesia_preferences_safely(): void
    {
        $url = GoogleSearchUrlBuilder::build('jasa pasang cctv & alarm', 'ID', 'id');

        $this->assertStringStartsWith('https://www.google.com/search?', $url);
        $this->assertStringContainsString('q=jasa%20pasang%20cctv%20%26%20alarm', $url);
        $this->assertStringContainsString('gl=id', $url);
        $this->assertStringContainsString('hl=id', $url);
        $this->assertStringContainsString('pws=0', $url);
    }

    public function test_compares_manual_snapshots_only_within_identical_configuration_and_device(): void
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

        $deviceCompare = SerpRankFormatter::compareDesktopVsMobile($currDesktopUp, $mobileSnap);
        $this->assertSame('desktop_better', $deviceCompare['status']);
        $this->assertSame('Desktop unggul 3 posisi', $deviceCompare['label']);
    }
}
