<?php

namespace App\Enums;

enum KeywordDataSource: string
{
    case Gsc = 'gsc';
    case Manual = 'manual';
    case InternalAnalysis = 'internal_analysis';

    public function label(): string
    {
        return match ($this) {
            self::Gsc => 'Google Search Console',
            self::Manual => 'Input Manual',
            self::InternalAnalysis => 'Analisis Internal',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Gsc => 'pass',
            self::Manual => 'info',
            self::InternalAnalysis => 'primary',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
