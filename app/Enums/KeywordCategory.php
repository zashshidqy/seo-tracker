<?php

namespace App\Enums;

enum KeywordCategory: string
{
    case Brand = 'brand';
    case NonBrand = 'non_brand';
    case Informational = 'informational';
    case Commercial = 'commercial';
    case Transactional = 'transactional';
    case Local = 'local';
    case Uncategorized = 'uncategorized';

    public function label(): string
    {
        return match ($this) {
            self::Brand => 'Brand',
            self::NonBrand => 'Non-brand',
            self::Informational => 'Informational',
            self::Commercial => 'Commercial',
            self::Transactional => 'Transactional',
            self::Local => 'Local',
            self::Uncategorized => 'Uncategorized',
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
