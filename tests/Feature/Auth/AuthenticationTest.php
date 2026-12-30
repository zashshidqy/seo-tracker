<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_renders_with_commercial_registration_and_password_recovery_links(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee('SEO TRACKER');
        $response->assertSee('images/branding/logo-mark.jpg');
        $response->assertDontSee('>ST<', false);
        $response->assertSee(route('register'));
        $response->assertSee(route('password.request'));
        $this->get('/register')->assertOk();
    }

    public function test_active_user_can_authenticate_with_valid_credentials(): void
    {
        $user = User::factory()->admin()->create([
            'password' => 'ValidPass#2026',
        ]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'ValidPass#2026',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard'));
    }

    public function test_user_cannot_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->admin()->create([
            'password' => 'ValidPass#2026',
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'WrongPassword',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->seoStaff()->inactive()->create([
            'password' => 'ValidPass#2026',
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'ValidPass#2026',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
    }

    public function test_user_deactivated_mid_session_is_logged_out_on_next_request(): void
    {
        $user = User::factory()->seoStaff()->create();

        $this->actingAs($user);
        $user->update(['is_active' => false]);

        $response = $this->get(route('dashboard'));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $user = User::factory()->admin()->create([
            'password' => 'ValidPass#2026',
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'WrongPassword',
            ]);
        }

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'ValidPass#2026',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan login', session('errors')->first('email'));
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->management()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_view_profile_and_update_password(): void
    {
        $user = User::factory()->seoStaff()->create([
            'password' => 'OldPassword#2026',
        ]);

        $this->actingAs($user)->get(route('profile.show'))->assertOk()->assertSee($user->email);

        $response = $this->actingAs($user)->put(route('profile.password.update'), [
            'current_password' => 'OldPassword#2026',
            'password' => 'NewPassword#2026',
            'password_confirmation' => 'NewPassword#2026',
        ]);

        $response->assertRedirect(route('profile.show'));
        $response->assertSessionHas('status');
        $this->assertTrue(Hash::check('NewPassword#2026', $user->fresh()->password));
    }

    public function test_password_update_rejects_wrong_current_password(): void
    {
        $user = User::factory()->seoStaff()->create([
            'password' => 'OldPassword#2026',
        ]);

        $response = $this->actingAs($user)
            ->from(route('profile.show'))
            ->put(route('profile.password.update'), [
                'current_password' => 'WrongCurrent',
                'password' => 'NewPassword#2026',
                'password_confirmation' => 'NewPassword#2026',
            ]);

        $response->assertRedirect(route('profile.show'));
        $response->assertSessionHasErrors('current_password');
    }
}
