<?php

namespace App\Enums;

enum GscReportType: string
{
    case Web = 'web';
    case Image = 'image';
    case Video = 'video';
    case News = 'news';
    case Discover = 'discover';
    case GoogleNews = 'googleNews';

    public function label(): string
    {
        return match ($this) {
            self::Web => 'Web',
            self::Image => 'Image',
            self::Video => 'Video',
            self::News => 'News',
            self::Discover => 'Discover',
            self::GoogleNews => 'Google News',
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
