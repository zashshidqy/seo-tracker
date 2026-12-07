<?php

namespace App\Enums;

enum SyncStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Partial = 'partial';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Antrean',
            self::Running => 'Berjalan',
            self::Completed => 'Selesai',
            self::Partial => 'Parsial',
            self::Failed => 'Gagal',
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
