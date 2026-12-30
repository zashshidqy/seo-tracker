<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case PastDue = 'past_due';
    case GracePeriod = 'grace_period';
    case Expired = 'expired';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';
    case Internal = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::Trial => 'Trial',
            self::Active => 'Active',
            self::PastDue => 'Past Due',
            self::GracePeriod => 'Grace Period',
            self::Expired => 'Expired',
            self::Suspended => 'Suspended',
            self::Cancelled => 'Cancelled',
            self::Internal => 'Internal',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Active, self::Internal => 'pass',
            self::Trial => 'info',
            self::PastDue, self::GracePeriod => 'warning',
            self::Expired, self::Suspended, self::Cancelled => 'fail',
        };
    }

    public function grantsAccess(): bool
    {
        return in_array($this, [self::Trial, self::Active, self::GracePeriod, self::Internal], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
