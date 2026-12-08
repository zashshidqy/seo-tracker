<?php

namespace App\Enums;

enum AiAnalysisStatus: string
{
    case Completed = 'completed';
    case Failed = 'failed';
    case RateLimited = 'rate_limited';
    case QuotaExhausted = 'quota_exhausted';
    case ConsentRequired = 'consent_required';
    case NotConfigured = 'not_configured';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Berhasil',
            self::Failed => 'Gagal API',
            self::RateLimited => 'Rate Limited (429)',
            self::QuotaExhausted => 'Kuota Harian Habis',
            self::ConsentRequired => 'Persetujuan Data Diperlukan',
            self::NotConfigured => 'Belum Terkonfigurasi',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Completed => 'pass',
            self::RateLimited, self::QuotaExhausted, self::ConsentRequired => 'warning',
            self::Failed => 'fail',
            self::NotConfigured => 'neutral',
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
