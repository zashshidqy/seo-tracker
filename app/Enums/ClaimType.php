<?php

namespace App\Enums;

enum ClaimType: string
{
    case CompanyVerification = 'company_verification';
    case CompanyDispute = 'company_dispute';
    case WebsiteClaim = 'website_claim';
    case AccessRequest = 'access_request';

    public function label(): string
    {
        return match ($this) {
            self::CompanyVerification => 'Verifikasi Perusahaan',
            self::CompanyDispute => 'Sengketa Identitas Perusahaan',
            self::WebsiteClaim => 'Klaim Kepemilikan Website',
            self::AccessRequest => 'Permintaan Akses Workspace',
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
