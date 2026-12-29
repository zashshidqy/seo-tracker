<?php

namespace App\Enums;

enum WebsiteVerificationMethod: string
{
    case Gsc = 'gsc';
    case DnsTxt = 'dns_txt';
    case HtmlFile = 'html_file';
    case MetaTag = 'meta_tag';

    public function label(): string
    {
        return match ($this) {
            self::Gsc => 'Google Search Console Property',
            self::DnsTxt => 'DNS TXT Record',
            self::HtmlFile => 'HTML Verification File',
            self::MetaTag => 'HTML Meta Tag',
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
