<?php

namespace App\Enums;

enum GscDataState: string
{
    case Final = 'final';
    case All = 'all';

    public function label(): string
    {
        return match ($this) {
            self::Final => 'Final',
            self::All => 'All (termasuk data segar)',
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
