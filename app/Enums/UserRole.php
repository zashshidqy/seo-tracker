<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case SeoStaff = 'seo_staff';
    case Management = 'management';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::SeoStaff => 'SEO Staff',
            self::Management => 'Management',
            self::Viewer => 'Viewer',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }
}
