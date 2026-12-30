<?php

namespace App\Enums;

enum CompanyRole: string
{
    case CompanyAdmin = 'company_admin';
    case Management = 'management';
    case SeoStaff = 'seo_staff';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::CompanyAdmin => 'Company Admin',
            self::Management => 'Management',
            self::SeoStaff => 'SEO Staff',
            self::Viewer => 'Viewer',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::CompanyAdmin => 'Mengelola anggota tim, website, langganan, dan pengaturan perusahaan.',
            self::Management => 'Memantau dashboard, performa pencarian, dan laporan eksekutif.',
            self::SeoStaff => 'Mengelola artikel, SEO Checker, Keyword Inventory, dan SEO Issues.',
            self::Viewer => 'Akses baca (read-only) tanpa mengubah data atau konfigurasi.',
        };
    }

    public function toUserRole(): UserRole
    {
        return match ($this) {
            self::CompanyAdmin => UserRole::Management,
            self::Management => UserRole::Management,
            self::SeoStaff => UserRole::SeoStaff,
            self::Viewer => UserRole::Viewer,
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
