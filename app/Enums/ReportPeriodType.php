<?php

namespace App\Enums;

enum ReportPeriodType: string
{
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Yearly = 'yearly';
    case Custom = 'custom';

    /**
     * @return list<self>
     */
    public static function ordered(): array
    {
        return [
            self::Weekly,
            self::Monthly,
            self::Yearly,
            self::Custom,
        ];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Weekly => 'Mingguan',
            self::Monthly => 'Bulanan',
            self::Yearly => 'Tahunan',
            self::Custom => 'Kustom',
        };
    }

    public function reportPrefix(): string
    {
        return match ($this) {
            self::Weekly => 'Laporan Mingguan',
            self::Monthly => 'Laporan Bulanan',
            self::Yearly => 'Laporan Tahunan',
            self::Custom => 'Laporan Kustom',
        };
    }
}
