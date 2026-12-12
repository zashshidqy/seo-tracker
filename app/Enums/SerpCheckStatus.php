<?php

namespace App\Enums;

enum SerpCheckStatus: string
{
    case Found = 'found';
    case NotFoundWithinLimit = 'not_found_within_limit';
    case Failed = 'failed';
    case ProviderUnconfigured = 'provider_unconfigured';

    public function label(): string
    {
        return match ($this) {
            self::Found => 'Ditemukan',
            self::NotFoundWithinLimit => 'Tidak ditemukan',
            self::Failed => 'Gagal diperiksa',
            self::ProviderUnconfigured => 'Provider belum dikonfigurasi',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Found => 'pass',
            self::NotFoundWithinLimit => 'neutral',
            self::Failed => 'fail',
            self::ProviderUnconfigured => 'warning',
        };
    }
}
