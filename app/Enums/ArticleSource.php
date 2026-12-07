<?php

namespace App\Enums;

enum ArticleSource: string
{
    case Manual = 'manual';
    case Csv = 'csv';
    case Sitemap = 'sitemap';
    case WpApi = 'wp_api';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Csv => 'Import CSV',
            self::Sitemap => 'WordPress Sitemap',
            self::WpApi => 'WordPress API',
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
