<?php

namespace Tests\Unit;

use App\Enums\UserRole;
use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserRoleTest extends TestCase
{
    public function test_user_role_enum_exposes_expected_values_and_labels(): void
    {
        $this->assertSame(['admin', 'seo_staff', 'management', 'viewer'], UserRole::values());
        $this->assertSame('Administrator', UserRole::Admin->label());
        $this->assertSame('SEO Staff', UserRole::SeoStaff->label());
        $this->assertSame('Management', UserRole::Management->label());
        $this->assertSame('Viewer', UserRole::Viewer->label());
    }

    public function test_user_role_helpers_work_consistently(): void
    {
        $admin = new User(['role' => UserRole::Admin, 'is_active' => true]);
        $staff = new User(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $management = new User(['role' => UserRole::Management, 'is_active' => false]);

        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->hasRole('admin', 'seo_staff'));
        $this->assertFalse($admin->isManagement());

        $this->assertTrue($staff->isSeoStaff());
        $this->assertTrue($staff->hasRole(UserRole::SeoStaff));
        $this->assertFalse($staff->hasRole(UserRole::Admin));

        $this->assertTrue($management->isManagement());
        $this->assertFalse($management->isActive());
    }
}
