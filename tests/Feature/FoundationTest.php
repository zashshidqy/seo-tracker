<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_configuration_uses_expected_branding_and_timezone(): void
    {
        $this->assertSame('SEO TRACKER', config('app.name'));
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame(['https://www.googleapis.com/auth/webmasters.readonly'], config('services.google.scopes'));
        $this->assertSame('1.0', config('seo.scoring.version'));
        $this->assertSame([80, 443], config('seo.crawler.allowed_ports'));
    }

    public function test_home_renders_commercial_landing_page_for_guests(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('SEO TRACKER');
        $response->assertSee(route('login'));
        $response->assertSee(route('register'));
    }

    public function test_home_redirects_authenticated_user_to_dashboard(): void
    {
        $user = User::factory()->admin()->create();

        $response = $this->actingAs($user)->get('/');

        $response->assertRedirect(route('dashboard'));
    }

    public function test_dashboard_requires_authentication(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_view_dashboard_with_honest_empty_states(): void
    {
        $user = User::factory()->seoStaff()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Google Search Console Performance');
        $response->assertSee('Belum Terhubung');
        $response->assertSee('bukan skor resmi Google');
        $response->assertSee($user->name);
    }

    public function test_role_middleware_enforces_server_side_authorization(): void
    {
        Route::middleware(['web', 'auth', 'active', 'role:admin'])
            ->get('/_test-admin-only', fn () => response('admin-ok', 200));

        $admin = User::factory()->admin()->create();
        $staff = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();

        $this->actingAs($admin)->get('/_test-admin-only')->assertOk()->assertSee('admin-ok');
        $this->actingAs($staff)->get('/_test-admin-only')->assertForbidden();
        $this->actingAs($management)->get('/_test-admin-only')->assertForbidden();
    }

    public function test_create_user_command_creates_internal_user_safely(): void
    {
        $this->artisan('app:create-user', [
            '--name' => 'Admin Internal',
            '--email' => 'admin.internal@example.test',
            '--role' => UserRole::Admin->value,
            '--password' => 'StrongPass#2026',
        ])->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'email' => 'admin.internal@example.test',
            'role' => UserRole::Admin->value,
            'is_active' => true,
        ]);
    }

    public function test_create_user_command_rejects_invalid_role(): void
    {
        $this->artisan('app:create-user', [
            '--name' => 'Invalid Role User',
            '--email' => 'invalid.role@example.test',
            '--role' => 'superadmin',
            '--password' => 'StrongPass#2026',
        ])->assertFailed();

        $this->assertDatabaseMissing('users', [
            'email' => 'invalid.role@example.test',
        ]);
    }

    public function test_database_seeder_does_not_create_demo_accounts_when_password_is_empty(): void
    {
        config(['seo.local_demo_password' => '']);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_database_seeder_creates_demo_accounts_in_testing_when_password_is_configured(): void
    {
        config(['seo.local_demo_password' => 'LocalTestSecret#99']);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 3);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue(Hash::check('LocalTestSecret#99', $admin->password));
    }

    public function test_database_seeder_never_creates_demo_accounts_in_production(): void
    {
        config(['seo.local_demo_password' => 'LocalTestSecret#99']);

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->artisan('db:seed', [
                '--class' => DatabaseSeeder::class,
                '--force' => true,
            ])->assertSuccessful();
        } finally {
            $this->app['env'] = $originalEnv;
        }

        $this->assertDatabaseCount('users', 0);
    }
}
