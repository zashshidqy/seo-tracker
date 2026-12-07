<?php

namespace App\Enums;

enum CheckStatus: string
{
    case Pass = 'pass';
    case Warning = 'warning';
    case Fail = 'fail';
    case NotApplicable = 'not_applicable';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Pass => 'Pass',
            self::Warning => 'Warning',
            self::Fail => 'Fail',
            self::NotApplicable => 'Not Applicable',
            self::Error => 'Error',
        };
    }

    public function countsTowardDenominator(): bool
    {
        return in_array($this, [self::Pass, self::Warning, self::Fail], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
