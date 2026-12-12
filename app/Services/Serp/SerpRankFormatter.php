<?php

namespace App\Services\Serp;

use App\Enums\SerpCheckStatus;
use App\Models\SerpRankSnapshot;

class SerpRankFormatter
{
    public const MAX_VISIBLE_RANK = 30;

    /**
     * Format an integer Organic Ranking recorded via manual observation.
     * - 1..10  => #1..#10, Halaman 1
     * - 11..20 => #11..#20, Halaman 2
     * - 21..30 => #21..#30, Halaman 3
     * - not_found_within_limit (after 30 organic listings checked) => 30+ (never #31)
     * - incomplete_check => Belum diperiksa lengkap (never 30+)
     * - failed => Gagal diperiksa (never 30+)
     * - null / unchecked => Belum diperiksa
     *
     * @return array{
     *     rank: ?int,
     *     rank_display: string,
     *     page_number: ?int,
     *     page_short: string,
     *     page_bucket: string,
     *     page_label: string,
     *     status_code: string,
     *     status_label: string,
     *     detail_note: ?string,
     *     badge_variant: string
     * }
     */
    public static function format(?int $rank, ?SerpCheckStatus $status = null, int $depth = self::MAX_VISIBLE_RANK): array
    {
        if ($status === SerpCheckStatus::Failed) {
            return [
                'rank' => null,
                'rank_display' => 'Gagal',
                'page_number' => null,
                'page_short' => '—',
                'page_bucket' => 'failed',
                'page_label' => 'Gagal diperiksa',
                'status_code' => $status->value,
                'status_label' => $status->label(),
                'detail_note' => 'Pemeriksaan gagal dan tidak dianggap sebagai 30+.',
                'badge_variant' => 'fail',
            ];
        }

        if ($status === SerpCheckStatus::IncompleteCheck) {
            return [
                'rank' => null,
                'rank_display' => 'Belum lengkap',
                'page_number' => null,
                'page_short' => '—',
                'page_bucket' => 'incomplete',
                'page_label' => 'Belum diperiksa lengkap',
                'status_code' => $status->value,
                'status_label' => $status->label(),
                'detail_note' => 'Pemeriksaan belum mencapai 30 hasil organik (bukan 30+).',
                'badge_variant' => 'warning',
            ];
        }

        if ($status === SerpCheckStatus::NotFoundWithinLimit) {
            return [
                'rank' => null,
                'rank_display' => '30+',
                'page_number' => null,
                'page_short' => '30+',
                'page_bucket' => '30_plus',
                'page_label' => '30+',
                'status_code' => $status->value,
                'status_label' => $status->label(),
                'detail_note' => "Tidak ditemukan setelah {$depth} hasil organik diperiksa",
                'badge_variant' => 'neutral',
            ];
        }

        if ($rank === null || $rank < 1) {
            return [
                'rank' => null,
                'rank_display' => '—',
                'page_number' => null,
                'page_short' => '—',
                'page_bucket' => 'unchecked',
                'page_label' => 'Belum diperiksa',
                'status_code' => 'unchecked',
                'status_label' => 'Belum diperiksa',
                'detail_note' => 'Belum ada hasil observasi manual.',
                'badge_variant' => 'neutral',
            ];
        }

        if ($rank > self::MAX_VISIBLE_RANK) {
            return [
                'rank' => null,
                'rank_display' => '30+',
                'page_number' => null,
                'page_short' => '30+',
                'page_bucket' => '30_plus',
                'page_label' => '30+',
                'status_code' => SerpCheckStatus::NotFoundWithinLimit->value,
                'status_label' => SerpCheckStatus::NotFoundWithinLimit->label(),
                'detail_note' => "Tidak ditemukan setelah {$depth} hasil organik diperiksa",
                'badge_variant' => 'neutral',
            ];
        }

        if ($rank <= 10) {
            return [
                'rank' => $rank,
                'rank_display' => '#'.$rank,
                'page_number' => 1,
                'page_short' => '1',
                'page_bucket' => 'page_1',
                'page_label' => 'Halaman 1',
                'status_code' => SerpCheckStatus::Found->value,
                'status_label' => SerpCheckStatus::Found->label(),
                'detail_note' => null,
                'badge_variant' => 'pass',
            ];
        }

        if ($rank <= 20) {
            return [
                'rank' => $rank,
                'rank_display' => '#'.$rank,
                'page_number' => 2,
                'page_short' => '2',
                'page_bucket' => 'page_2',
                'page_label' => 'Halaman 2',
                'status_code' => SerpCheckStatus::Found->value,
                'status_label' => SerpCheckStatus::Found->label(),
                'detail_note' => null,
                'badge_variant' => 'info',
            ];
        }

        return [
            'rank' => $rank,
            'rank_display' => '#'.$rank,
            'page_number' => 3,
            'page_short' => '3',
            'page_bucket' => 'page_3',
            'page_label' => 'Halaman 3',
            'status_code' => SerpCheckStatus::Found->value,
            'status_label' => SerpCheckStatus::Found->label(),
            'detail_note' => null,
            'badge_variant' => 'warning',
        ];
    }

    /**
     * Format concise Google page label for side-by-side Desktop / Mobile display (e.g. "1", "1 / 2", "30+ / 1").
     * Never averages Desktop and Mobile pages.
     *
     * @param  array{page_short: string}  $desktopFmt
     * @param  array{page_short: string}  $mobileFmt
     */
    public static function formatCombinedPageLabel(array $desktopFmt, array $mobileFmt): string
    {
        $d = $desktopFmt['page_short'];
        $m = $mobileFmt['page_short'];

        if ($d === '—' && $m === '—') {
            return '—';
        }

        if ($d === $m) {
            return $d;
        }

        return "{$d} / {$m}";
    }

    /**
     * Compare two manual snapshots from the EXACT SAME tracking configuration, device, country, language, and method.
     * Never converts not_found_within_limit into #31.
     *
     * @return array{status: string, label: string, delta: ?int, badge_variant: string}
     */
    public static function compareSnapshots(?SerpRankSnapshot $current, ?SerpRankSnapshot $previous): array
    {
        if ($current === null) {
            return [
                'status' => 'unchecked',
                'label' => 'Belum diperiksa',
                'delta' => null,
                'badge_variant' => 'neutral',
            ];
        }

        if ($current->status === SerpCheckStatus::Failed) {
            return [
                'status' => 'failed',
                'label' => 'Gagal diperiksa',
                'delta' => null,
                'badge_variant' => 'fail',
            ];
        }

        if ($current->status === SerpCheckStatus::IncompleteCheck) {
            return [
                'status' => 'incomplete',
                'label' => 'Belum diperiksa lengkap',
                'delta' => null,
                'badge_variant' => 'warning',
            ];
        }

        if ($current->status === SerpCheckStatus::NotFoundWithinLimit || $current->domain_rank === null) {
            return [
                'status' => 'not_found',
                'label' => '30+',
                'delta' => null,
                'badge_variant' => 'neutral',
            ];
        }

        if (
            $previous === null
            || $previous->tracking_configuration_id !== $current->tracking_configuration_id
            || $previous->device !== $current->device
            || $previous->country_code !== $current->country_code
            || $previous->language_code !== $current->language_code
            || $previous->source_type !== $current->source_type
        ) {
            return [
                'status' => 'new',
                'label' => 'Observasi pertama',
                'delta' => null,
                'badge_variant' => 'info',
            ];
        }

        if ($previous->status !== SerpCheckStatus::Found || $previous->domain_rank === null) {
            return [
                'status' => 'newly_found',
                'label' => 'Baru ditemukan',
                'delta' => null,
                'badge_variant' => 'info',
            ];
        }

        $delta = $previous->domain_rank - $current->domain_rank;

        if ($delta > 0) {
            return [
                'status' => 'up',
                'label' => 'Naik '.$delta,
                'delta' => $delta,
                'badge_variant' => 'pass',
            ];
        }

        if ($delta < 0) {
            return [
                'status' => 'down',
                'label' => 'Turun '.abs($delta),
                'delta' => $delta,
                'badge_variant' => 'fail',
            ];
        }

        return [
            'status' => 'stable',
            'label' => 'Stabil',
            'delta' => 0,
            'badge_variant' => 'neutral',
        ];
    }

    /**
     * Compare Desktop and Mobile latest snapshots side-by-side without merging or averaging.
     *
     * @return array{status: string, label: string, gap: ?int, badge_variant: string}
     */
    public static function compareDesktopVsMobile(?SerpRankSnapshot $desktop, ?SerpRankSnapshot $mobile): array
    {
        $desktopFound = $desktop !== null && $desktop->status === SerpCheckStatus::Found && $desktop->domain_rank !== null;
        $mobileFound = $mobile !== null && $mobile->status === SerpCheckStatus::Found && $mobile->domain_rank !== null;

        if (! $desktopFound && ! $mobileFound) {
            return [
                'status' => 'unavailable',
                'label' => 'Belum cukup data untuk dibandingkan',
                'gap' => null,
                'badge_variant' => 'neutral',
            ];
        }

        if ($desktopFound && ! $mobileFound) {
            return [
                'status' => 'desktop_only',
                'label' => 'Hanya tercatat di Desktop',
                'gap' => null,
                'badge_variant' => 'info',
            ];
        }

        if (! $desktopFound && $mobileFound) {
            return [
                'status' => 'mobile_only',
                'label' => 'Hanya tercatat di Mobile',
                'gap' => null,
                'badge_variant' => 'info',
            ];
        }

        $diff = $mobile->domain_rank - $desktop->domain_rank;
        if ($diff === 0) {
            return [
                'status' => 'equal',
                'label' => 'Posisi sama (#'.$desktop->domain_rank.')',
                'gap' => 0,
                'badge_variant' => 'pass',
            ];
        }

        if ($diff > 0) {
            return [
                'status' => 'desktop_better',
                'label' => 'Desktop unggul '.$diff.' posisi',
                'gap' => $diff,
                'badge_variant' => 'info',
            ];
        }

        return [
            'status' => 'mobile_better',
            'label' => 'Mobile unggul '.abs($diff).' posisi',
            'gap' => $diff,
            'badge_variant' => 'warning',
        ];
    }

    /**
     * Compare two integer organic positions for the EXACT SAME keyword + article URL + device + country + language.
     *
     * @return array{status: string, label: string, delta: ?int, badge_variant: string}
     */
    public static function compareSameArticleUrl(?int $currentPosition, ?int $previousPosition): array
    {
        if ($currentPosition === null || $currentPosition < 1 || $currentPosition > self::MAX_VISIBLE_RANK) {
            return [
                'status' => 'unavailable',
                'label' => 'Perbandingan belum dapat dilakukan',
                'delta' => null,
                'badge_variant' => 'neutral',
            ];
        }

        if ($previousPosition === null || $previousPosition < 1 || $previousPosition > self::MAX_VISIBLE_RANK) {
            return [
                'status' => 'first',
                'label' => 'Observasi pertama',
                'delta' => null,
                'badge_variant' => 'info',
            ];
        }

        $delta = $previousPosition - $currentPosition;

        if ($delta > 0) {
            return [
                'status' => 'up',
                'label' => 'Naik '.$delta.' posisi',
                'delta' => $delta,
                'badge_variant' => 'pass',
            ];
        }

        if ($delta < 0) {
            return [
                'status' => 'down',
                'label' => 'Turun '.abs($delta).' posisi',
                'delta' => $delta,
                'badge_variant' => 'fail',
            ];
        }

        return [
            'status' => 'stable',
            'label' => 'Stabil',
            'delta' => 0,
            'badge_variant' => 'neutral',
        ];
    }
}
