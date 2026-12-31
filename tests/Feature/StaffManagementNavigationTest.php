<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffManagementNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_and_management_see_simplified_six_item_navigation_with_collapsible_seo_tools(): void
    {
        foreach ([UserRole::SeoStaff, UserRole::Management] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
            ]);

            $dashboard = $this->actingAs($user)->get(route('dashboard'));
            $dashboard->assertOk();

            $html = (string) $dashboard->getContent();

            // 6 primary menu items present
            $dashboard->assertSee('data-staff-nav', false);
            $dashboard->assertSee('Dashboard');
            $dashboard->assertSee('Pages & Content');
            $dashboard->assertSee('SEO Analysis');
            $dashboard->assertSee('Search Intelligence');
            $dashboard->assertSee('Team & Settings');
            $dashboard->assertSee('Search Performance');
            $dashboard->assertSee('Reports');
            $dashboard->assertSee('Profile');

            // SEO Tools collapsible submenu exists and contains permitted tools
            $dashboard->assertSee('id="nbGroupSeoAnalysis"', false);
            $dashboard->assertSee('Site Audit');
            $dashboard->assertSee('Competitor Intelligence');
            $dashboard->assertSee('SEO Issues');
            $dashboard->assertSee('Rank Tracking');
            $dashboard->assertSee('AI SEO Assistant');

            // Admin-only navigation MUST NEVER appear for Staff or Management
            $dashboard->assertDontSee('Google Connection');
            $dashboard->assertDontSee('User Management');
            $dashboard->assertDontSee('AI Admin &amp; Quotas', false);
            $dashboard->assertDontSee('Operations');

            // Exactly 1 active sidebar item on Dashboard (and SEO Tools submenu starts collapsed)
            $this->assertSame(1, substr_count($html, 'aria-current="page"'));
            $dashboard->assertSee('aria-expanded="false"', false);

            // Opening an SEO Tools submenu auto-expands SEO Tools and activates ONLY that submenu item
            $checker = $this->actingAs($user)->get(route('audits.index'));
            $checker->assertOk();
            $checkerHtml = (string) $checker->getContent();
            $this->assertSame(1, substr_count($checkerHtml, 'aria-current="page"'));
            $checker->assertSee('class="nb-nav-group is-open"', false);
            $checker->assertSee('aria-expanded="true"', false);
        }
    }

    public function test_admin_retains_full_administrative_navigation_and_backend_blocks_staff_from_admin_routes(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $management = User::factory()->create(['role' => UserRole::Management, 'is_active' => true]);

        // Admin keeps full administrative navigation
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('data-staff-nav', false)
            ->assertSee('Google Connection')
            ->assertSee('Settings')
            ->assertSee('User Management')
            ->assertSee('Operations')
            ->assertSee('AI Admin &amp; Quotas', false);

        // Backend authorization strictly blocks Staff & Management from all Admin endpoints
        $adminRoutes = [
            route('settings.edit'),
            route('users.index'),
            route('operations.index'),
            route('google.connection.show'),
            route('ai.usage.admin'),
        ];

        foreach ([$staff, $management] as $nonAdmin) {
            foreach ($adminRoutes as $url) {
                $this->actingAs($nonAdmin)->get($url)->assertForbidden();
            }
        }
    }
}
