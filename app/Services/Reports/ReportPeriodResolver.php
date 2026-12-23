<?php

namespace App\Services\Reports;

use App\Enums\ReportPeriodType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class ReportPeriodResolver
{
    /**
     * @var array<int, string>
     */
    private const MONTHS_ID = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * @var array<int, string>
     */
    private const MONTHS_SHORT_ID = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function resolve(array $filters, ?CarbonImmutable $now = null): ReportPeriod
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $today = ($now ?? CarbonImmutable::now($timezone))->timezone($timezone)->startOfDay();

        $rawType = is_string($filters['period_type'] ?? null) ? trim($filters['period_type']) : '';
        $hasExplicitDates = filled($filters['start_date'] ?? null) || filled($filters['end_date'] ?? null);

        if ($rawType === '' && $hasExplicitDates) {
            $type = ReportPeriodType::Custom;
        } else {
            $type = ReportPeriodType::tryFrom($rawType) ?? ReportPeriodType::Monthly;
        }

        return match ($type) {
            ReportPeriodType::Weekly => $this->resolveWeekly($filters, $today, $timezone),
            ReportPeriodType::Monthly => $this->resolveMonthly($filters, $today, $timezone),
            ReportPeriodType::Yearly => $this->resolveYearly($filters, $today, $timezone),
            ReportPeriodType::Custom => $this->resolveCustom($filters, $today, $timezone),
        };
    }

    public static function monthName(int $month): string
    {
        return self::MONTHS_ID[$month] ?? (string) $month;
    }

    public static function shortMonthName(int $month): string
    {
        return self::MONTHS_SHORT_ID[$month] ?? (string) $month;
    }

    public static function formatDateId(CarbonImmutable $date): string
    {
        return $date->day.' '.self::shortMonthName($date->month).' '.$date->year;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function resolveWeekly(array $filters, CarbonImmutable $today, string $timezone): ReportPeriod
    {
        $rawWeek = is_string($filters['week'] ?? null) ? trim($filters['week']) : '';
        $anchor = $today;

        if (preg_match('/^(\d{4})-W(\d{2})$/', $rawWeek, $matches) === 1) {
            $isoYear = (int) $matches[1];
            $isoWeek = (int) $matches[2];
            $candidate = CarbonImmutable::now($timezone)->setISODate($isoYear, $isoWeek, 1)->startOfDay();
            if ($candidate->lessThanOrEqualTo($today->endOfWeek(CarbonInterface::SUNDAY))) {
                $anchor = $candidate;
            }
        }

        $start = $anchor->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
        $end = $anchor->endOfWeek(CarbonInterface::SUNDAY)->endOfDay();

        $prevStart = $start->subWeek()->startOfDay();
        $prevEnd = $end->subWeek()->endOfDay();

        $label = self::formatDateId($start).' – '.self::formatDateId($end).' (Minggu '.$start->isoWeek().', '.$start->isoWeekYear().')';
        $prevLabel = self::formatDateId($prevStart).' – '.self::formatDateId($prevEnd);

        return new ReportPeriod(
            type: ReportPeriodType::Weekly,
            startDate: $start->toDateString(),
            endDate: $end->toDateString(),
            startBoundaryUtc: $start->utc(),
            endBoundaryUtc: $end->utc(),
            previousStartDate: $prevStart->toDateString(),
            previousEndDate: $prevEnd->toDateString(),
            previousStartBoundaryUtc: $prevStart->utc(),
            previousEndBoundaryUtc: $prevEnd->utc(),
            label: $label,
            title: ReportPeriodType::Weekly->reportPrefix().' — '.$label,
            previousLabel: $prevLabel,
            timezone: $timezone,
            weekValue: sprintf('%04d-W%02d', $start->isoWeekYear(), $start->isoWeek()),
            monthValue: $start->format('Y-m'),
            yearValue: (int) $start->year,
            bucketMode: 'daily',
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function resolveMonthly(array $filters, CarbonImmutable $today, string $timezone): ReportPeriod
    {
        $rawMonth = is_string($filters['month'] ?? null) ? trim($filters['month']) : '';
        $anchor = $today->startOfMonth();

        if (preg_match('/^(\d{4})-(\d{2})$/', $rawMonth, $matches) === 1) {
            $parsed = CarbonImmutable::createFromFormat('Y-m-d', $rawMonth.'-01', $timezone);
            if ($parsed !== false && $parsed->startOfMonth()->lessThanOrEqualTo($today->endOfMonth())) {
                $anchor = $parsed->startOfMonth();
            }
        }

        $start = $anchor->startOfMonth()->startOfDay();
        $end = $anchor->endOfMonth()->endOfDay();

        $prevAnchor = $start->subMonthNoOverflow();
        $prevStart = $prevAnchor->startOfMonth()->startOfDay();
        $prevEnd = $prevAnchor->endOfMonth()->endOfDay();

        $label = self::monthName($start->month).' '.$start->year;
        $prevLabel = self::monthName($prevStart->month).' '.$prevStart->year;

        return new ReportPeriod(
            type: ReportPeriodType::Monthly,
            startDate: $start->toDateString(),
            endDate: $end->toDateString(),
            startBoundaryUtc: $start->utc(),
            endBoundaryUtc: $end->utc(),
            previousStartDate: $prevStart->toDateString(),
            previousEndDate: $prevEnd->toDateString(),
            previousStartBoundaryUtc: $prevStart->utc(),
            previousEndBoundaryUtc: $prevEnd->utc(),
            label: $label,
            title: ReportPeriodType::Monthly->reportPrefix().' — '.$label,
            previousLabel: $prevLabel,
            timezone: $timezone,
            weekValue: sprintf('%04d-W%02d', $today->isoWeekYear(), $today->isoWeek()),
            monthValue: $start->format('Y-m'),
            yearValue: (int) $start->year,
            bucketMode: 'daily',
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function resolveYearly(array $filters, CarbonImmutable $today, string $timezone): ReportPeriod
    {
        $rawYear = $filters['year'] ?? null;
        $year = is_numeric($rawYear) ? (int) $rawYear : (int) $today->year;
        if ($year < 2020 || $year > (int) $today->year) {
            $year = (int) $today->year;
        }

        $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, $timezone)->startOfDay();
        $end = CarbonImmutable::create($year, 12, 31, 23, 59, 59, $timezone)->endOfDay();

        $prevStart = $start->subYear()->startOfYear()->startOfDay();
        $prevEnd = $start->subYear()->endOfYear()->endOfDay();

        $label = 'Tahun '.$year;
        $prevLabel = 'Tahun '.($year - 1);

        return new ReportPeriod(
            type: ReportPeriodType::Yearly,
            startDate: $start->toDateString(),
            endDate: $end->toDateString(),
            startBoundaryUtc: $start->utc(),
            endBoundaryUtc: $end->utc(),
            previousStartDate: $prevStart->toDateString(),
            previousEndDate: $prevEnd->toDateString(),
            previousStartBoundaryUtc: $prevStart->utc(),
            previousEndBoundaryUtc: $prevEnd->utc(),
            label: $label,
            title: ReportPeriodType::Yearly->reportPrefix().' — '.$label,
            previousLabel: $prevLabel,
            timezone: $timezone,
            weekValue: sprintf('%04d-W%02d', $today->isoWeekYear(), $today->isoWeek()),
            monthValue: $today->format('Y-m'),
            yearValue: $year,
            bucketMode: 'monthly',
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function resolveCustom(array $filters, CarbonImmutable $today, string $timezone): ReportPeriod
    {
        $rawStart = is_string($filters['start_date'] ?? null) ? trim($filters['start_date']) : '';
        $rawEnd = is_string($filters['end_date'] ?? null) ? trim($filters['end_date']) : '';

        $start = $rawStart !== ''
            ? CarbonImmutable::createFromFormat('Y-m-d', $rawStart, $timezone)->startOfDay()
            : $today->startOfMonth()->startOfDay();
        $end = $rawEnd !== ''
            ? CarbonImmutable::createFromFormat('Y-m-d', $rawEnd, $timezone)->endOfDay()
            : $today->endOfDay();

        if ($start->greaterThan($end)) {
            [$start, $end] = [$end->startOfDay(), $start->endOfDay()];
        }

        $spanDays = (int) $start->startOfDay()->diffInDays($end->startOfDay()) + 1;
        $prevEnd = $start->subDay()->endOfDay();
        $prevStart = $prevEnd->subDays($spanDays - 1)->startOfDay();

        $label = self::formatDateId($start).' – '.self::formatDateId($end);
        $prevLabel = self::formatDateId($prevStart).' – '.self::formatDateId($prevEnd);
        $bucketMode = $spanDays > 90 ? 'monthly' : 'daily';

        return new ReportPeriod(
            type: ReportPeriodType::Custom,
            startDate: $start->toDateString(),
            endDate: $end->toDateString(),
            startBoundaryUtc: $start->utc(),
            endBoundaryUtc: $end->utc(),
            previousStartDate: $prevStart->toDateString(),
            previousEndDate: $prevEnd->toDateString(),
            previousStartBoundaryUtc: $prevStart->utc(),
            previousEndBoundaryUtc: $prevEnd->utc(),
            label: $label,
            title: ReportPeriodType::Custom->reportPrefix().' — '.$label,
            previousLabel: $prevLabel,
            timezone: $timezone,
            weekValue: sprintf('%04d-W%02d', $start->isoWeekYear(), $start->isoWeek()),
            monthValue: $start->format('Y-m'),
            yearValue: (int) $start->year,
            bucketMode: $bucketMode,
        );
    }
}
