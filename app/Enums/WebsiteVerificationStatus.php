<?php

namespace App\Enums;

enum WebsiteVerificationStatus: string
{
    case Unverified = 'unverified';
    case TagDetected = 'tag_detected';
    case Pending = 'pending';
    case Verified = 'verified';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Unverified => 'Belum Dipasang',
            self::TagDetected => 'Kode Terdeteksi',
            self::Pending => 'Verifikasi Google Belum Selesai',
            self::Verified => 'Terverifikasi',
            self::Failed => 'Verifikasi Gagal',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Verified => 'pass',
            self::TagDetected => 'info',
            self::Pending => 'warning',
            self::Failed => 'fail',
            self::Unverified => 'neutral',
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
