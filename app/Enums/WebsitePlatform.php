<?php

namespace App\Enums;

enum WebsitePlatform: string
{
    case WordPress = 'wordpress';
    case CustomPhp = 'custom_php';
    case Laravel = 'laravel';
    case NextJs = 'nextjs';
    case React = 'react';
    case StaticHtml = 'static_html';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::WordPress => 'WordPress',
            self::CustomPhp => 'Custom PHP',
            self::Laravel => 'Laravel',
            self::NextJs => 'Next.js',
            self::React => 'React',
            self::StaticHtml => 'HTML Statis',
            self::Other => 'Platform / CMS Lainnya',
        };
    }

    public function connectorLabel(): string
    {
        return match ($this) {
            self::WordPress => 'WordPress Connector (REST API + HTML Fallback)',
            default => 'Generic Website Connector (Public HTML & Sitemap)',
        };
    }

    public function requiresJsRenderingNote(): bool
    {
        return in_array($this, [self::NextJs, self::React], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
