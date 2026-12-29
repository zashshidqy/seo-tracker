<?php

namespace App\Enums;

enum SubscriptionMode: string
{
    case Internal = 'internal';
    case Commercial = 'commercial';

    public function label(): string
    {
        return match ($this) {
            self::Internal => 'Internal Mode (Operasional Perusahaan)',
            self::Commercial => 'Commercial Mode (SaaS Pelanggan)',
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
