<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ApplicationSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_view_and_update_settings(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $staff = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();

        $this->actingAs($staff)->get(route('settings.edit'))->assertForbidden();
        $this->actingAs($management)->get(route('settings.edit'))->assertForbidden();

        $this->actingAs($admin)->get(route('settings.edit'))->assertOk();

        // Sitemap URL outside submitted allowlist must be rejected.
        $this->actingAs($admin)
            ->from(route('settings.edit'))
            ->put(route('settings.update'), [
                'allowed_hosts' => "blog.example.test\nwww.example.test",
                'sitemap_url' => 'https://other.invalid/wp-sitemap.xml',
                'crawl_timeout' => 15,
                'crawl_max_bytes' => 5242880,
                'crawl_max_redirects' => 5,
                'crawl_concurrency' => 1,
                'crawl_delay_ms' => 1000,
            ])
            ->assertRedirect(route('settings.edit'))
            ->assertSessionHasErrors('sitemap_url');

        // Valid update persists settings and records activity log.
        $this->actingAs($admin)
            ->put(route('settings.update'), [
                'allowed_hosts' => "blog.example.test\nwww.example.test\n127.0.0.1\nlocalhost",
                'sitemap_url' => 'https://blog.example.test/wp-sitemap.xml',
                'crawl_timeout' => 20,
                'crawl_max_bytes' => 4194304,
                'crawl_max_redirects' => 3,
                'crawl_concurrency' => 2,
                'crawl_delay_ms' => 1500,
            ])
            ->assertRedirect(route('settings.edit'))
            ->assertSessionHas('status');

        $allowedHosts = ApplicationSetting::query()->where('key', 'allowed_hosts')->firstOrFail()->typedValue();
        $this->assertSame(['blog.example.test', 'www.example.test'], $allowedHosts);
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.updated', 'user_id' => $admin->id]);
    }

    public function test_only_admin_can_manage_users_and_cannot_deactivate_self(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $staff = User::factory()->seoStaff()->create();

        $this->actingAs($staff)->get(route('users.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('users.index'))->assertOk();

        // Create internal user.
        $this->actingAs($admin)
            ->post(route('users.store'), [
                'name' => 'Manager Baru',
                'email' => 'manager.baru@example.test',
                'role' => UserRole::Management->value,
                'password' => 'SecurePass#2026',
                'password_confirmation' => 'SecurePass#2026',
                'is_active' => '1',
            ])
            ->assertRedirect(route('users.index'));

        $created = User::query()->where('email', 'manager.baru@example.test')->firstOrFail();
        $this->assertSame(UserRole::Management, $created->role);
        $this->assertTrue($created->isActive());

        // Deactivate another user succeeds.
        $this->actingAs($admin)
            ->patch(route('users.toggle-active', $created))
            ->assertRedirect(route('users.index'));
        $this->assertFalse($created->fresh()->isActive());

        // Self-deactivation is forbidden.
        $this->actingAs($admin)
            ->patch(route('users.toggle-active', $admin))
            ->assertForbidden();
        $this->assertTrue($admin->fresh()->isActive());
    }
}
