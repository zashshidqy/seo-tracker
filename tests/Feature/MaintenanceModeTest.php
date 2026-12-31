<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Settings\MaintenanceModeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_enable_update_and_disable_maintenance_mode_and_retain_access(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin, 'is_master_admin' => true,
            'is_active' => true,
        ]);

        $eta = now()->addHours(2)->format('Y-m-d\TH:i');

        $this->actingAs($admin)
            ->put(route('settings.maintenance.update'), [
                'maintenance_enabled' => '1',
                'maintenance_title' => 'Pembaruan Sistem SEO TRACKER',
                'maintenance_description' => 'Sedang dilakukan upgrade database dan optimasi layanan.',
                'maintenance_eta' => $eta,
            ])
            ->assertRedirect(route('settings.edit'));

        // Admin retains full access to dashboard and settings and sees clear active banner.
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Maintenance Mode Sedang Aktif', false);

        $this->actingAs($admin)
            ->get(route('settings.edit'))
            ->assertOk()
            ->assertSee('Pembaruan Sistem SEO TRACKER', false)
            ->assertSee('Aktif (HTTP 503)', false);

        // Admin disables maintenance mode again.
        $this->actingAs($admin)
            ->put(route('settings.maintenance.update'), [
                'maintenance_enabled' => '0',
                'maintenance_title' => 'Pembaruan Sistem SEO TRACKER',
                'maintenance_description' => 'Sedang dilakukan upgrade database dan optimasi layanan.',
                'maintenance_eta' => '',
            ])
            ->assertRedirect(route('settings.edit'));

        $this->assertFalse(app(MaintenanceModeService::class)->isEnabled());
    }

    public function test_non_admin_and_guests_receive_http_503_with_retry_after_and_no_redirect_loop(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin, 'is_master_admin' => true,
            'is_active' => true,
            'password' => Hash::make('SecretPass123!'),
        ]);
        $staff = User::factory()->create([
            'role' => UserRole::SeoStaff,
            'is_active' => true,
        ]);
        $management = User::factory()->create([
            'role' => UserRole::Management,
            'is_active' => true,
        ]);

        app(MaintenanceModeService::class)->update([
            'maintenance_enabled' => true,
            'maintenance_title' => 'Website Sedang Dalam Pemeliharaan',
            'maintenance_description' => 'Sistem sedang diperbarui untuk peningkatan stabilitas.',
            'maintenance_eta' => now()->addHour()->format('Y-m-d\TH:i'),
        ], $admin);

        // Guest on root and protected pages gets direct 503 (never a redirect loop).
        $guestRoot = $this->get('/');
        $guestRoot->assertStatus(503);
        $guestRoot->assertHeader('Retry-After');
        $guestRoot->assertSee('Website Sedang Dalam Pemeliharaan', false);
        $guestRoot->assertSee('Sistem sedang diperbarui untuk peningkatan stabilitas.', false);

        $this->get(route('dashboard'))
            ->assertStatus(503)
            ->assertHeader('Retry-After');

        // Login page remains accessible so Admin is never locked out.
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Mode Pemeliharaan Aktif', false);

        // Admin can log in during maintenance mode and immediately access dashboard.
        $this->post(route('login.store'), [
            'email' => $admin->email,
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('master-admin.dashboard'));

        $this->get(route('dashboard'))->assertOk();

        // Logout works cleanly.
        $this->post(route('logout'))->assertRedirect(route('login'));

        // Non-admin users receive 503 HTML on web routes and 503 JSON on JSON requests.
        $this->actingAs($staff)
            ->get(route('dashboard'))
            ->assertStatus(503)
            ->assertHeader('Retry-After')
            ->assertSee('Website Sedang Dalam Pemeliharaan', false);

        $this->actingAs($management)
            ->get(route('articles.index'))
            ->assertStatus(503)
            ->assertHeader('Retry-After');

        $this->actingAs($staff)
            ->getJson(route('dashboard'))
            ->assertStatus(503)
            ->assertHeader('Retry-After')
            ->assertJson([
                'maintenance' => true,
                'title' => 'Website Sedang Dalam Pemeliharaan',
            ]);

        // Non-admin can still log out cleanly during maintenance mode.
        $this->actingAs($staff)
            ->post(route('logout'))
            ->assertRedirect(route('login'));
    }

    public function test_non_admin_cannot_toggle_maintenance_mode(): void
    {
        $staff = User::factory()->create([
            'role' => UserRole::SeoStaff,
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->put(route('settings.maintenance.update'), [
                'maintenance_enabled' => '1',
                'maintenance_title' => 'Attempted Hack',
                'maintenance_description' => 'Should be forbidden.',
            ])
            ->assertForbidden();

        $this->assertFalse(app(MaintenanceModeService::class)->isEnabled());
    }
}
