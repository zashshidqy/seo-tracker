<?php

namespace App\Services\Shared;

use App\Enums\PeriodPreset;
use Carbon\CarbonImmutable;
use Throwable;

class PeriodRangeService
{
    /**
     * Resolve a consistent, validated period range for Ranking Monitor & GSC Performance.
     *
     * Rules:
     * - 1 minggu = 7 hari (inclusive)
     * - 1 bulan = 1 bulan kalender
     * - 3 bulan = 3 bulan kalender
     * - 6 bulan = 6 bulan kalender
     * - 1 tahun = 1 tahun kalender
     * - Kustom = user-selected start_date .. end_date (no future dates, start <= end, within maxHistoryMonths if set)
     */
    public function resolve(
        ?string $rawPeriod,
        ?string $rawStartDate,
        ?string $rawEndDate,
        string $timezone = 'Asia/Jakarta',
        ?int $maxHistoryMonths = null,
        ?CarbonImmutable $referenceNow = null,
    ): PeriodRange {
        $today = ($referenceNow ?? CarbonImmutable::now($timezone))->setTimezone($timezone)->startOfDay();
        $maxDate = $today->toDateString();
        $minDate = $maxHistoryMonths !== null
            ? $today->subMonthsNoOverflow($maxHistoryMonths)->toDateString()
            : null;

        $trimmedPeriod = strtolower(trim((string) $rawPeriod));
        $trimmedStart = trim((string) $rawStartDate);
        $trimmedEnd = trim((string) $rawEndDate);

        $isExplicit = $trimmedPeriod !== '' || $trimmedStart !== '' || $trimmedEnd !== '';

        // Legacy alias compatibility (e.g., 30d -> 1m, 90d -> 3m)
        $preset = match ($trimmedPeriod) {
            '7d', '1w' => PeriodPreset::OneWeek,
            '1m', '30d' => PeriodPreset::OneMonth,
            '3m', '90d' => PeriodPreset::ThreeMonths,
            '6m' => PeriodPreset::SixMonths,
            '1y', '12m' => PeriodPreset::OneYear,
            'custom' => PeriodPreset::Custom,
            '' => ($trimmedStart !== '' || $trimmedEnd !== '')
                ? PeriodPreset::Custom
                : PeriodPreset::default(),
            default => PeriodPreset::default(),
        };

        if ($preset === PeriodPreset::Custom) {
            return $this->resolveCustom(
                $trimmedStart,
                $trimmedEnd,
                $today,
                $timezone,
                $maxDate,
                $minDate,
                $maxHistoryMonths,
                $isExplicit
            );
        }

        [$start, $end] = $this->computePresetBounds($preset, $today);
        [$prevStart, $prevEnd] = $this->computePreviousBounds($preset, $start, $end);

        return new PeriodRange(
            preset: $preset,
            startDate: $start->toDateString(),
            endDate: $end->toDateString(),
            previousStartDate: $prevStart->toDateString(),
            previousEndDate: $prevEnd->toDateString(),
            timezone: $timezone,
            maxDate: $maxDate,
            minDate: $minDate,
            isExplicit: $isExplicit,
            isValid: true,
            error: null,
        );
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function computePresetBounds(PeriodPreset $preset, CarbonImmutable $today): array
    {
        $end = $today;

        $start = match ($preset) {
            PeriodPreset::OneWeek => $end->subDays(6),
            PeriodPreset::OneMonth => $end->subMonthNoOverflow(),
            PeriodPreset::ThreeMonths => $end->subMonthsNoOverflow(3),
            PeriodPreset::SixMonths => $end->subMonthsNoOverflow(6),
            PeriodPreset::OneYear => $end->subYearNoOverflow(),
            PeriodPreset::Custom => $end->subMonthNoOverflow(),
        };

        return [$start, $end];
    }

    /**
     * Compute matching comparison period immediately preceding the active range.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function computePreviousBounds(PeriodPreset $preset, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $prevEnd = $start->subDay();

        $prevStart = match ($preset) {
            PeriodPreset::OneWeek => $prevEnd->subDays(6),
            PeriodPreset::OneMonth => $prevEnd->subMonthNoOverflow(),
            PeriodPreset::ThreeMonths => $prevEnd->subMonthsNoOverflow(3),
            PeriodPreset::SixMonths => $prevEnd->subMonthsNoOverflow(6),
            PeriodPreset::OneYear => $prevEnd->subYearNoOverflow(),
            PeriodPreset::Custom => $prevEnd->subDays((int) $start->diffInDays($end)),
        };

        return [$prevStart, $prevEnd];
    }

    private function resolveCustom(
        string $rawStart,
        string $rawEnd,
        CarbonImmutable $today,
        string $timezone,
        string $maxDate,
        ?string $minDate,
        ?int $maxHistoryMonths,
        bool $isExplicit,
    ): PeriodRange {
        [$fallbackStart, $fallbackEnd] = $this->computePresetBounds(PeriodPreset::default(), $today);
        [$fallbackPrevStart, $fallbackPrevEnd] = $this->computePreviousBounds(PeriodPreset::default(), $fallbackStart, $fallbackEnd);

        $invalid = fn (string $message): PeriodRange => new PeriodRange(
            preset: PeriodPreset::Custom,
            startDate: $rawStart !== '' ? $rawStart : $fallbackStart->toDateString(),
            endDate: $rawEnd !== '' ? $rawEnd : $fallbackEnd->toDateString(),
            previousStartDate: $fallbackPrevStart->toDateString(),
            previousEndDate: $fallbackPrevEnd->toDateString(),
            timezone: $timezone,
            maxDate: $maxDate,
            minDate: $minDate,
            isExplicit: $isExplicit,
            isValid: false,
            error: $message,
        );

        if ($rawStart === '' || $rawEnd === '') {
            return $invalid('Tanggal mulai dan tanggal akhir wajib diisi untuk periode Kustom.');
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawStart) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawEnd) !== 1) {
            return $invalid('Format tanggal tidak valid. Gunakan format YYYY-MM-DD.');
        }

        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $rawStart, $timezone);
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $rawEnd, $timezone);
        } catch (Throwable) {
            return $invalid('Tanggal kustom tidak dapat dibaca.');
        }

        if ($start->toDateString() !== $rawStart || $end->toDateString() !== $rawEnd) {
            return $invalid('Tanggal yang dimasukkan tidak valid di kalender.');
        }

        if ($start->greaterThan($end)) {
            return $invalid('Tanggal mulai tidak boleh melebihi tanggal akhir.');
        }

        if ($start->greaterThan($today) || $end->greaterThan($today)) {
            return $invalid('Tanggal masa depan tidak diperbolehkan. Pilih tanggal hingga hari ini ('.$maxDate.').');
        }

        if ($minDate !== null && $start->toDateString() < $minDate) {
            return $invalid("Rentang tanggal melebihi batas histori data yang tersedia ({$maxHistoryMonths} bulan terakhir, mulai {$minDate}).");
        }

        [$prevStart, $prevEnd] = $this->computePreviousBounds(PeriodPreset::Custom, $start, $end);

        return new PeriodRange(
            preset: PeriodPreset::Custom,
            startDate: $start->toDateString(),
            endDate: $end->toDateString(),
            previousStartDate: $prevStart->toDateString(),
            previousEndDate: $prevEnd->toDateString(),
            timezone: $timezone,
            maxDate: $maxDate,
            minDate: $minDate,
            isExplicit: $isExplicit,
            isValid: true,
            error: null,
        );
    }
}
