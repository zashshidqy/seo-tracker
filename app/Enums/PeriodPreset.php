<?php

namespace App\Enums;

enum PeriodPreset: string
{
    case OneWeek = '7d';
    case OneMonth = '1m';
    case ThreeMonths = '3m';
    case SixMonths = '6m';
    case OneYear = '1y';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::OneWeek => '1 Minggu',
            self::OneMonth => '1 Bulan',
            self::ThreeMonths => '3 Bulan',
            self::SixMonths => '6 Bulan',
            self::OneYear => '1 Tahun',
            self::Custom => 'Kustom',
        };
    }

    public static function default(): self
    {
        return self::OneMonth;
    }

    /**
     * Ordered list of all 6 standard period options shared by Ranking Monitor & GSC Performance.
     *
     * @return list<self>
     */
    public static function ordered(): array
    {
        return [
            self::OneWeek,
            self::OneMonth,
            self::ThreeMonths,
            self::SixMonths,
            self::OneYear,
            self::Custom,
        ];
    }
}
