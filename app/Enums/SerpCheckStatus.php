<?php

namespace App\Enums;

enum SerpCheckStatus: string
{
    case Found = 'found';
    case NotFoundWithinLimit = 'not_found_within_limit';
    case IncompleteCheck = 'incomplete_check';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Found => 'Ditemukan',
            self::NotFoundWithinLimit => 'Tidak ditemukan (30+)',
            self::IncompleteCheck => 'Belum diperiksa lengkap',
            self::Failed => 'Gagal diperiksa',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Found => 'Ditemukan',
            self::NotFoundWithinLimit => '30+',
            self::IncompleteCheck => 'Belum lengkap',
            self::Failed => 'Gagal diperiksa',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Found => 'pass',
            self::NotFoundWithinLimit => 'neutral',
            self::IncompleteCheck => 'warning',
            self::Failed => 'fail',
        };
    }
}
