<?php

namespace App\Enums;

enum CheckCategory: string
{
    case Metadata = 'metadata';
    case Content = 'content';
    case Keyword = 'keyword';
    case Image = 'image';
    case Link = 'link';
    case Technical = 'technical';

    public function label(): string
    {
        return match ($this) {
            self::Metadata => 'Metadata',
            self::Content => 'Content Structure',
            self::Keyword => 'Keyword Optimization',
            self::Image => 'Image Optimization',
            self::Link => 'Link Optimization',
            self::Technical => 'Technical SEO',
        };
    }

    public function maxWeight(): int
    {
        return match ($this) {
            self::Metadata => 25,
            self::Content => 20,
            self::Keyword => 15,
            self::Image => 10,
            self::Link => 10,
            self::Technical => 20,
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
