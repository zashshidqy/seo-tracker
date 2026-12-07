<?php

namespace App\Enums;

enum AuditStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Partial = 'partial';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Antrean',
            self::Running => 'Berjalan',
            self::Completed => 'Selesai',
            self::Partial => 'Parsial',
            self::Failed => 'Gagal',
            self::Cancelled => 'Dibatalkan',
            self::Blocked => 'Diblokir (Robots)',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Completed,
            self::Partial,
            self::Failed,
            self::Cancelled,
            self::Blocked,
        ], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
