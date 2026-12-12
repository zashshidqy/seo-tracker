<?php

namespace Tests\Unit;

use App\Services\KeywordMonitor\KeywordRankingFormatter;
use PHPUnit\Framework\TestCase;

class KeywordRankingFormatterTest extends TestCase
{
    public function test_formats_exact_boundaries_decimals_over_30_and_null_positions(): void
    {
        $cases = [
            [1.0, 'Halaman 1', '#1', 'page_1', '1.0'],
            [4.2, 'Halaman 1', '#4', 'page_1', '4.2'],
            [10.0, 'Halaman 1', '#10', 'page_1', '10.0'],
            [11.0, 'Halaman 2', '#11', 'page_2', '11.0'],
            [12.6, 'Halaman 2', '#13', 'page_2', '12.6'],
            [20.0, 'Halaman 2', '#20', 'page_2', '20.0'],
            [21.0, 'Halaman 3', '#21', 'page_3', '21.0'],
            [23.4, 'Halaman 3', '#23', 'page_3', '23.4'],
            [30.0, 'Halaman 3', '#30', 'page_3', '30.0'],
            [30.5, '30+', '30+', 'page_30_plus', '30.5'],
            [38.5, '30+', '30+', 'page_30_plus', '38.5'],
        ];

        foreach ($cases as [$pos, $expectedPage, $expectedRank, $expectedBucket, $expectedDisplay]) {
            $res = KeywordRankingFormatter::formatPosition($pos);
            $this->assertSame($expectedPage, $res['page_label'], "Page mismatch for {$pos}");
            $this->assertSame($expectedRank, $res['rank_display'], "Rank mismatch for {$pos}");
            $this->assertSame($expectedBucket, $res['page_bucket'], "Bucket mismatch for {$pos}");
            $this->assertSame($expectedDisplay, $res['position_display'], "Display mismatch for {$pos}");
            $this->assertSame($pos, $res['raw_position']);
        }

        // Null position must NEVER be classified as 30+
        $nullRes = KeywordRankingFormatter::formatPosition(null);
        $this->assertSame('unavailable', $nullRes['page_bucket']);
        $this->assertSame('Tidak tersedia', $nullRes['page_label']);
        $this->assertSame('—', $nullRes['rank_display']);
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

        // Previous period has no data at all -> Tidak tersedia (never Stabil)
        $unavail = KeywordRankingFormatter::comparePosition(4.5, null, false);
        $this->assertSame('unavailable', $unavail['status']);
        $this->assertSame('Tidak tersedia', $unavail['label']);
    }
}
