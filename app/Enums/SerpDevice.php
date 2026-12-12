<?php

namespace App\Enums;

enum SerpDevice: string
{
    case Desktop = 'desktop';
    case Mobile = 'mobile';

    public function label(): string
    {
        return match ($this) {
            self::Desktop => 'Desktop',
            self::Mobile => 'Mobile',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Desktop => 'bi-laptop',
            self::Mobile => 'bi-phone',
        };
    }

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        return [self::Desktop, self::Mobile];
    }
}
