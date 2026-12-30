<?php

namespace App\Enums;

enum CompanyVerificationStatus: string
{
    case Unverified = 'unverified';
    case EmailVerified = 'email_verified';
    case WebsiteVerified = 'website_verified';
    case CompanyVerificationPending = 'company_verification_pending';
    case CompanyVerified = 'company_verified';
    case Suspended = 'suspended';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Unverified => 'Unverified',
            self::EmailVerified => 'Email Verified',
            self::WebsiteVerified => 'Website Verified',
            self::CompanyVerificationPending => 'Company Verification Pending',
            self::CompanyVerified => 'Company Verified',
            self::Suspended => 'Suspended',
            self::Rejected => 'Rejected',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::CompanyVerified => 'pass',
            self::WebsiteVerified, self::EmailVerified => 'info',
            self::CompanyVerificationPending, self::Unverified => 'warning',
            self::Suspended, self::Rejected => 'fail',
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
