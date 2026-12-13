<?php

namespace App\Services\KeywordMonitor;

class KeywordRankingFormatter
{
    public const MAX_DISPLAYED_RANK = 30;

    public const STABLE_DELTA_THRESHOLD = 0.2;

    /**
     * Classify Google SERP page strictly using the raw unrounded average position:
     * - 1..10.0        => Halaman 1
     * - >10.0..20.0    => Halaman 2 (e.g. 10.4 => Halaman 2)
     * - >20.0..30.0    => Halaman 3 (e.g. 25.2 => Halaman 3)
     * - >30.0          => 30+ (e.g. 35.8 => 30+)
     * - null / <= 0    => Tidak tersedia (never 30+)
     *
     * Raw position is never altered for storage/calculations; rounding applies to approximate display only.
     *
     * @return array{
     *     raw_position: ?float,
     *     position_display: string,
     *     rounded_rank: ?int,
     *     rank_display: string,
     *     approx_rank_display: string,
     *     page_bucket: 'page_1'|'page_2'|'page_3'|'page_30_plus'|'unavailable',
     *     page_label: string,
     *     badge_variant: string
     * }
     */
    public static function formatPosition(?float $avgPosition): array
    {
        if ($avgPosition === null || $avgPosition <= 0.0 || ! is_finite($avgPosition)) {
            return [
                'raw_position' => null,
                'position_display' => '—',
                'rounded_rank' => null,
                'rank_display' => '—',
                'approx_rank_display' => 'Tidak tersedia',
                'page_bucket' => 'unavailable',
                'page_label' => 'Tidak tersedia',
                'range_bucket' => 'unavailable',
                'range_label' => 'Tidak tersedia',
                'range_short' => '—',
                'badge_variant' => 'neutral',
            ];
        }

        $rounded = max(1, (int) round($avgPosition, 0, PHP_ROUND_HALF_UP));
        $positionDisplay = number_format($avgPosition, 1);

        if ($avgPosition <= 10.0) {
            return [
                'raw_position' => $avgPosition,
                'position_display' => $positionDisplay,
                'rounded_rank' => $rounded,
                'rank_display' => "#{$rounded}",
                'approx_rank_display' => "Sekitar #{$rounded}",
                'page_bucket' => 'page_1',
                'page_label' => 'Halaman 1',
                'range_bucket' => 'range_1_10',
                'range_label' => 'Rentang posisi rata-rata 1–10',
                'range_short' => 'Rentang 1–10',
                'badge_variant' => 'pass',
            ];
        }

        if ($avgPosition <= 20.0) {
            return [
                'raw_position' => $avgPosition,
                'position_display' => $positionDisplay,
                'rounded_rank' => $rounded,
                'rank_display' => "#{$rounded}",
                'approx_rank_display' => "Sekitar #{$rounded}",
                'page_bucket' => 'page_2',
                'page_label' => 'Halaman 2',
                'range_bucket' => 'range_11_20',
                'range_label' => 'Rentang posisi rata-rata 11–20',
                'range_short' => 'Rentang 11–20',
                'badge_variant' => 'info',
            ];
        }

        if ($avgPosition <= 30.0) {
            return [
                'raw_position' => $avgPosition,
                'position_display' => $positionDisplay,
                'rounded_rank' => $rounded,
                'rank_display' => "#{$rounded}",
                'approx_rank_display' => "Sekitar #{$rounded}",
                'page_bucket' => 'page_3',
                'page_label' => 'Halaman 3',
                'range_bucket' => 'range_21_30',
                'range_label' => 'Rentang posisi rata-rata 21–30',
                'range_short' => 'Rentang 21–30',
                'badge_variant' => 'warning',
            ];
        }

        return [
            'raw_position' => $avgPosition,
            'position_display' => $positionDisplay,
            'rounded_rank' => $rounded,
            'rank_display' => '30+',
            'approx_rank_display' => '30+',
            'page_bucket' => 'page_30_plus',
            'page_label' => '30+',
            'range_bucket' => 'range_gt_30',
            'range_label' => 'Rentang posisi rata-rata di atas 30',
            'range_short' => 'Di atas 30',
            'badge_variant' => 'neutral',
        ];
    }

    /**
     * Compare two equivalent-length non-overlapping periods (smaller GSC position = better ranking).
     * Never labels a keyword without comparison data as "Stabil" or rising from 30+.
     *
     * @return array{
     *     status: 'up'|'down'|'stable'|'new'|'unavailable',
     *     label: string,
     *     delta: ?float,
     *     previous_position: ?float,
     *     badge_variant: string
     * }
     */
    public static function comparePosition(
        ?float $currentPosition,
        ?float $previousPosition,
        bool $previousPeriodHasData,
    ): array {
        if ($currentPosition === null || $currentPosition <= 0.0) {
            return [
                'status' => 'unavailable',
                'label' => 'Data pembanding tidak tersedia',
                'delta' => null,
                'previous_position' => null,
                'badge_variant' => 'neutral',
            ];
        }

        if (! $previousPeriodHasData) {
            return [
                'status' => 'unavailable',
                'label' => 'Data pembanding tidak tersedia',
                'delta' => null,
                'previous_position' => null,
                'badge_variant' => 'neutral',
            ];
        }

        if ($previousPosition === null || $previousPosition <= 0.0) {
            return [
                'status' => 'new',
                'label' => 'Data baru',
                'delta' => null,
                'previous_position' => null,
                'badge_variant' => 'info',
            ];
        }

        $delta = round($previousPosition - $currentPosition, 1);

        if (abs($delta) < self::STABLE_DELTA_THRESHOLD) {
            return [
                'status' => 'stable',
                'label' => 'Stabil',
                'delta' => 0.0,
                'previous_position' => $previousPosition,
                'badge_variant' => 'neutral',
            ];
        }

        if ($delta > 0.0) {
            return [
                'status' => 'up',
                'label' => 'Naik '.number_format($delta, 1),
                'delta' => $delta,
                'previous_position' => $previousPosition,
                'badge_variant' => 'pass',
            ];
        }

        return [
            'status' => 'down',
            'label' => 'Turun '.number_format(abs($delta), 1),
            'delta' => $delta,
            'previous_position' => $previousPosition,
            'badge_variant' => 'fail',
        ];
    }
}
