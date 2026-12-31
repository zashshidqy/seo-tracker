<?php

namespace Tests\Feature;

use App\Http\Controllers\MasterAdminSecurityController;
use App\Models\User;
use App\Services\Security\TotpService;
use App\Services\Tenancy\TenantContextService;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class V2SecurityAndMfaTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_master_admin_and_company_admin_are_blocked_from_all_legacy_global_platform_routes(): void
    {
        $legacyAdmin = User::factory()->admin()->create(['is_master_admin' => false]);
        $companyOwner = User::factory()->management()->create();
        app(TenantContextService::class)->createCompanyForUser($companyOwner, 'PT Tenant A');

        $globalPlatformRoutes = [
            route('users.index'),
            route('admin.data-management.index'),
            route('admin.subscriptions.index'),
            route('operations.index'),
            route('settings.edit'),
            route('google.connection.show'),
            route('ai.usage.admin'),
        ];

        foreach ([$legacyAdmin, $companyOwner] as $actor) {
            foreach ($globalPlatformRoutes as $url) {
                $this->actingAs($actor)->get($url)->assertForbidden();
            }
        }
    }

    public function test_master_admin_granular_platform_capabilities_are_strictly_enforced_across_all_modules(): void
    {
        app(SaasCatalogSeeder::class)->run();

        $owner = User::factory()->management()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($owner, 'PT Client One');

        $supportAgent = User::factory()->masterAdmin()->create(['platform_role' => 'support_agent']);
        $billingSupport = User::factory()->masterAdmin()->create(['platform_role' => 'billing_support']);
        $technicalSupport = User::factory()->masterAdmin()->create(['platform_role' => 'technical_support']);

        // Support Agent: allowed tickets & leads; DENIED plans, billing, integrations, companies, audit logs, platform settings
        $this->actingAs($supportAgent)->get(route('master-admin.tickets.index'))->assertOk();
        $this->actingAs($supportAgent)->get(route('master-admin.leads.index'))->assertOk();
        $this->actingAs($supportAgent)->get(route('master-admin.plans.index'))->assertForbidden();
        $this->actingAs($supportAgent)->get(route('master-admin.billing.index'))->assertForbidden();
        $this->actingAs($supportAgent)->get(route('master-admin.serp-provider.index'))->assertForbidden();
        $this->actingAs($supportAgent)->get(route('master-admin.email-provider.index'))->assertForbidden();
        $this->actingAs($supportAgent)->get(route('master-admin.google-integration.index'))->assertForbidden();
        $this->actingAs($supportAgent)->get(route('master-admin.companies.index'))->assertForbidden();
        $this->actingAs($supportAgent)->post(route('master-admin.companies.support-enter', $company), ['reason' => 'Unauthorized check'])->assertForbidden();
        $this->actingAs($supportAgent)->get(route('master-admin.audit-logs.index'))->assertForbidden();
        $this->actingAs($supportAgent)->get(route('master-admin.platform.index'))->assertForbidden();

        // Billing Support: allowed plans & billing; DENIED SERP, Email, Platform Settings, Abuse
        $this->actingAs($billingSupport)->get(route('master-admin.plans.index'))->assertOk();
        $this->actingAs($billingSupport)->get(route('master-admin.billing.index'))->assertOk();
        $this->actingAs($billingSupport)->get(route('master-admin.serp-provider.index'))->assertForbidden();
        $this->actingAs($billingSupport)->get(route('master-admin.email-provider.index'))->assertForbidden();
        $this->actingAs($billingSupport)->get(route('master-admin.platform.index'))->assertForbidden();

        // Technical Support: allowed SERP, System Health, Abuse; DENIED Plans & Billing
        $this->actingAs($technicalSupport)->get(route('master-admin.serp-provider.index'))->assertOk();
        $this->actingAs($technicalSupport)->get(route('master-admin.system.index'))->assertOk();
        $this->actingAs($technicalSupport)->get(route('master-admin.abuse.index'))->assertOk();
        $this->actingAs($technicalSupport)->get(route('master-admin.plans.index'))->assertForbidden();
        $this->actingAs($technicalSupport)->get(route('master-admin.billing.index'))->assertForbidden();
    }

    public function test_registration_always_enforces_mandatory_phone_number_even_without_client_hidden_flag(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Bypass Attempt',
            'email' => 'bypass@example.test',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'accept_terms' => '1',
            // Explicitly omitting phone_field_present and phone_number
        ]);

        $response->assertSessionHasErrors('phone_number');
        $this->assertDatabaseMissing('users', ['email' => 'bypass@example.test']);
    }

    public function test_master_admin_totp_mfa_setup_login_challenge_recovery_code_and_disable(): void
    {
        $totp = app(TotpService::class);
        $master = User::factory()->masterAdmin()->create([
            'email' => 'platform-owner@seotracker.test',
            'password' => 'MasterPass123!',
        ]);

        // 1. Initiate MFA setup
        $this->actingAs($master)
            ->post(route('master-admin.account.mfa.setup'))
            ->assertRedirect(route('master-admin.account.index'));

        $pendingSecret = (string) session(MasterAdminSecurityController::SESSION_PENDING_SECRET);
        $this->assertNotEmpty($pendingSecret);

        // 2. Enable MFA using valid RFC 6238 TOTP code
        $validCode = $totp->generateCode($pendingSecret);
        $enableResponse = $this->actingAs($master)
            ->post(route('master-admin.account.mfa.enable'), [
                'current_password' => 'MasterPass123!',
                'totp_code' => $validCode,
            ]);

        $enableResponse->assertRedirect(route('master-admin.account.index'));
        $recoveryCodes = session('mfa_recovery_codes_once');
        $this->assertIsArray($recoveryCodes);
        $this->assertCount(8, $recoveryCodes);

        $master->refresh();
        $this->assertTrue($master->hasMfaEnabled());
        $this->assertSame($pendingSecret, Crypt::decryptString((string) $master->mfa_secret_encrypted));

        // 3. Logout and attempt login -> MUST stop at MFA challenge (guest until verified!)
        $this->post(route('logout'));
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'platform-owner@seotracker.test',
            'password' => 'MasterPass123!',
        ])->assertRedirect(route('mfa.challenge.show'));

        $this->assertGuest();

        // 4. Reject wrong MFA code
        $this->post(route('mfa.challenge.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertGuest();

        // 5. Verify with valid TOTP code -> logs in!
        $this->post(route('mfa.challenge.verify'), ['code' => $totp->generateCode($pendingSecret)])
            ->assertRedirect(route('master-admin.dashboard'));
        $this->assertAuthenticatedAs($master);

        // 6. Logout and verify single-use recovery code works ONCE and cannot be reused
        $this->post(route('logout'));
        $this->post(route('login.store'), [
            'email' => 'platform-owner@seotracker.test',
            'password' => 'MasterPass123!',
        ])->assertRedirect(route('mfa.challenge.show'));

        $firstRecovery = $recoveryCodes[0];
        $this->post(route('mfa.challenge.verify'), ['code' => $firstRecovery])
            ->assertRedirect(route('master-admin.dashboard'));
        $this->assertAuthenticatedAs($master);

        // Reusing consumed recovery code MUST fail
        $this->post(route('logout'));
        $this->post(route('login.store'), [
            'email' => 'platform-owner@seotracker.test',
            'password' => 'MasterPass123!',
        ]);
        $this->post(route('mfa.challenge.verify'), ['code' => $firstRecovery])
            ->assertSessionHasErrors('code');

        // 7. Complete login with TOTP and disable MFA safely
        $this->post(route('mfa.challenge.verify'), ['code' => $totp->generateCode($pendingSecret)])
            ->assertRedirect(route('master-admin.dashboard'));

        $this->actingAs($master)
            ->post(route('master-admin.account.mfa.disable'), [
                'current_password' => 'MasterPass123!',
                'verification_code' => $totp->generateCode($pendingSecret),
            ])
            ->assertRedirect(route('master-admin.account.index'));

        $this->assertFalse($master->fresh()->hasMfaEnabled());
    }
}
