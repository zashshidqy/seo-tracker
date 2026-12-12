<?php

namespace App\Services\KeywordMonitor;

class KeywordRankingFormatter
{
    public const MAX_DISPLAYED_RANK = 30;

    public const STABLE_DELTA_THRESHOLD = 0.2;

    /**
     * Format raw GSC average position into consistent rank and Google SERP page display.
     * Raw position is kept unmodified for storage and calculations; rounding applies to display only.
     *
     * @return array{
     *     raw_position: ?float,
     *     position_display: string,
     *     rounded_rank: ?int,
     *     rank_display: string,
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
                'page_bucket' => 'unavailable',
                'page_label' => 'Tidak tersedia',
                'badge_variant' => 'neutral',
            ];
        }

        $rounded = max(1, (int) round($avgPosition, 0, PHP_ROUND_HALF_UP));
        $positionDisplay = number_format($avgPosition, 1);

        if ($rounded <= 10) {
            return [
                'raw_position' => $avgPosition,
                'position_display' => $positionDisplay,
                'rounded_rank' => $rounded,
                'rank_display' => "#{$rounded}",
                'page_bucket' => 'page_1',
                'page_label' => 'Halaman 1',
                'badge_variant' => 'pass',
            ];
        }

        if ($rounded <= 20) {
            return [
                'raw_position' => $avgPosition,
                'position_display' => $positionDisplay,
                'rounded_rank' => $rounded,
                'rank_display' => "#{$rounded}",
                'page_bucket' => 'page_2',
                'page_label' => 'Halaman 2',
                'badge_variant' => 'info',
            ];
        }

        if ($rounded <= self::MAX_DISPLAYED_RANK) {
            return [
                'raw_position' => $avgPosition,
                'position_display' => $positionDisplay,
                'rounded_rank' => $rounded,
                'rank_display' => "#{$rounded}",
                'page_bucket' => 'page_3',
                'page_label' => 'Halaman 3',
                'badge_variant' => 'warning',
            ];
        }

        return [
            'raw_position' => $avgPosition,
            'position_display' => $positionDisplay,
            'rounded_rank' => $rounded,
            'rank_display' => '30+',
            'page_bucket' => 'page_30_plus',
            'page_label' => '30+',
            'badge_variant' => 'neutral',
        ];
    }

    /**
     * Compare two equivalent-length periods (smaller GSC position = better ranking).
     * Never labels a keyword without comparison data as "Stabil".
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
                'label' => 'Tidak tersedia',
                'delta' => null,
                'previous_position' => null,
                'badge_variant' => 'neutral',
            ];
        }

        if (! $previousPeriodHasData) {
            return [
                'status' => 'unavailable',
                'label' => 'Tidak tersedia',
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
