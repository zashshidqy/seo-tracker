<?php

namespace App\Enums;

enum SerpCheckStatus: string
{
    case Found = 'found';
    case NotFoundWithinLimit = 'not_found_within_limit';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Found => 'Ditemukan',
            self::NotFoundWithinLimit => 'Tidak ditemukan dalam 30 hasil',
            self::Failed => 'Gagal diperiksa',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Found => 'Ditemukan',
            self::NotFoundWithinLimit => 'Tidak ditemukan',
            self::Failed => 'Gagal diperiksa',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Found => 'pass',
            self::NotFoundWithinLimit => 'neutral',
            self::Failed => 'fail',
        };
    }
}
