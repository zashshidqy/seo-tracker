<?php

namespace Tests\Unit;

use App\Services\KeywordMonitor\KeywordRankingFormatter;
use PHPUnit\Framework\TestCase;

class KeywordRankingFormatterTest extends TestCase
{
    public function test_classifies_pages_using_raw_unrounded_position_boundaries_and_handles_null(): void
    {
        $cases = [
            [1.0, 'Halaman 1', '#1', 'Sekitar #1', 'page_1', '1.0'],
            [3.4, 'Halaman 1', '#3', 'Sekitar #3', 'page_1', '3.4'],
            [10.0, 'Halaman 1', '#10', 'Sekitar #10', 'page_1', '10.0'],
            // > 10.0 to 20.0 MUST be Halaman 2 (including 10.4!)
            [10.4, 'Halaman 2', '#10', 'Sekitar #10', 'page_2', '10.4'],
            [12.6, 'Halaman 2', '#13', 'Sekitar #13', 'page_2', '12.6'],
            [19.6, 'Halaman 2', '#20', 'Sekitar #20', 'page_2', '19.6'],
            [20.0, 'Halaman 2', '#20', 'Sekitar #20', 'page_2', '20.0'],
            // > 20.0 to 30.0 MUST be Halaman 3 (including 20.4!)
            [20.4, 'Halaman 3', '#20', 'Sekitar #20', 'page_3', '20.4'],
            [25.2, 'Halaman 3', '#25', 'Sekitar #25', 'page_3', '25.2'],
            [30.0, 'Halaman 3', '#30', 'Sekitar #30', 'page_3', '30.0'],
            // > 30.0 MUST be 30+ (including 30.4!)
            [30.4, '30+', '30+', '30+', 'page_30_plus', '30.4'],
            [35.8, '30+', '30+', '30+', 'page_30_plus', '35.8'],
        ];

        foreach ($cases as [$pos, $expectedPage, $expectedRank, $expectedApprox, $expectedBucket, $expectedDisplay]) {
            $res = KeywordRankingFormatter::formatPosition($pos);
            $this->assertSame($expectedPage, $res['page_label'], "Page mismatch for {$pos}");
            $this->assertSame($expectedRank, $res['rank_display'], "Rank mismatch for {$pos}");
            $this->assertSame($expectedApprox, $res['approx_rank_display'], "Approx rank mismatch for {$pos}");
            $this->assertSame($expectedBucket, $res['page_bucket'], "Bucket mismatch for {$pos}");
            $this->assertSame($expectedDisplay, $res['position_display'], "Display mismatch for {$pos}");
            $this->assertSame($pos, $res['raw_position']);
        }

        // Null position must NEVER be classified as 30+
        $nullRes = KeywordRankingFormatter::formatPosition(null);
        $this->assertSame('unavailable', $nullRes['page_bucket']);
        $this->assertSame('Tidak tersedia', $nullRes['page_label']);
        $this->assertSame('—', $nullRes['rank_display']);
        $this->assertSame('Tidak tersedia', $nullRes['approx_rank_display']);
        $this->assertNotSame('30+', $nullRes['rank_display']);
        $this->assertNotSame('30+', $nullRes['page_label']);
    }

    public function test_compares_positions_accurately_and_never_marks_missing_history_as_stable(): void
    {
        // Improved: 8.0 -> 5.0 = Naik 3.0
        $up = KeywordRankingFormatter::comparePosition(5.0, 8.0, true);
        $this->assertSame('up', $up['status']);
        $this->assertSame('Naik 3.0', $up['label']);

        // Worsened: 5.0 -> 8.2 = Turun 3.2
        $down = KeywordRankingFormatter::comparePosition(8.2, 5.0, true);
        $this->assertSame('down', $down['status']);
        $this->assertSame('Turun 3.2', $down['label']);

        // Stable: 5.0 -> 5.1
        $stable = KeywordRankingFormatter::comparePosition(5.1, 5.0, true);
        $this->assertSame('stable', $stable['status']);
        $this->assertSame('Stabil', $stable['label']);

        // New keyword when previous period exists for site but not this query
        $new = KeywordRankingFormatter::comparePosition(4.5, null, true);
        $this->assertSame('new', $new['status']);
        $this->assertSame('Data baru', $new['label']);
        $this->assertNotSame('stable', $new['status']);

        // Previous period has no data at all -> Data pembanding tidak tersedia
        $unavail = KeywordRankingFormatter::comparePosition(4.5, null, false);
        $this->assertSame('unavailable', $unavail['status']);
        $this->assertSame('Data pembanding tidak tersedia', $unavail['label']);
    }
}
