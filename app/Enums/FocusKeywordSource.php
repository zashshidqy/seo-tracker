<?php

namespace App\Enums;

enum FocusKeywordSource: string
{
    case Yoast = 'yoast';
    case Manual = 'manual';
    case None = 'none';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Yoast => 'Yoast SEO',
            self::Manual => 'Manual',
            self::None => 'Belum Ditentukan',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Yoast => 'pass',
            self::Manual => 'info',
            self::None => 'warning',
        };
    }
}
