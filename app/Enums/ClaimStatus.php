<?php

namespace App\Enums;

enum ClaimStatus: string
{
    case Pending = 'pending';
    case NeedsMoreEvidence = 'needs_more_evidence';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Transferred = 'transferred';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Review',
            self::NeedsMoreEvidence => 'Butuh Bukti Tambahan',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Transferred => 'Kepemilikan Dipindahkan',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Approved, self::Transferred => 'pass',
            self::Pending, self::NeedsMoreEvidence => 'warning',
            self::Rejected => 'fail',
            self::Cancelled => 'neutral',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::NeedsMoreEvidence], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
