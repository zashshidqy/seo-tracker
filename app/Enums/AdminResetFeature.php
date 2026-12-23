<?php

namespace App\Enums;

enum AdminResetFeature: string
{
    case SeoChecker = 'seo_checker';
    case AuditHistory = 'audit_history';
    case SeoIssues = 'seo_issues';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::SeoChecker => 'SEO Checker',
            self::AuditHistory => 'Audit History',
            self::SeoIssues => 'SEO Issues',
        };
    }
}
