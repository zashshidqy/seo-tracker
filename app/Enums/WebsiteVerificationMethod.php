<?php

namespace App\Enums;

enum WebsiteVerificationMethod: string
{
    case MetaTag = 'meta_tag';
    case DnsTxt = 'dns_txt';
    case HtmlFile = 'html_file';
    case GaGtm = 'ga_gtm';
    case Gsc = 'gsc';

    public function label(): string
    {
        return match ($this) {
            self::MetaTag => 'HTML Meta Tag (Direkomendasikan)',
            self::DnsTxt => 'DNS TXT Record',
            self::HtmlFile => 'HTML Verification File',
            self::GaGtm => 'Google Analytics / Tag Manager',
            self::Gsc => 'Google Search Console Property',
        };
    }

    public function shortDescription(): string
    {
        return match ($this) {
            self::MetaTag => 'Tempelkan satu baris kode meta tag resmi Google di bagian HEAD website (untuk URL-prefix property).',
            self::DnsTxt => 'Tambahkan TXT record resmi Google pada pengaturan DNS domain Anda (wajib untuk Domain property).',
            self::HtmlFile => 'Unggah file HTML verifikasi resmi Google ke folder root website Anda (untuk URL-prefix property).',
            self::GaGtm => 'Gunakan Google Analytics atau Tag Manager yang sudah terpasang apabila akun Google Anda memiliki izin yang sesuai.',
            self::Gsc => 'Verifikasi langsung melalui properti Google Search Console yang sudah terhubung.',
        };
    }

    /**
     * Primary user-selectable methods for the Website Connection Wizard.
     *
     * @return list<self>
     */
    public static function wizardCases(): array
    {
        return [
            self::MetaTag,
            self::DnsTxt,
            self::HtmlFile,
            self::GaGtm,
        ];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
