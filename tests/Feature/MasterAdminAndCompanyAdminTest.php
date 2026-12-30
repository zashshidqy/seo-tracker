<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Models\CompanyInvitation;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Services\Email\EmailProviderConfigService;
use App\Services\Tenancy\TenantContextService;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterAdminAndCompanyAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_master_admin_can_access_master_admin_panel_and_manage_companies_and_email_provider(): void
    {
        app(SaasCatalogSeeder::class)->run();

        $masterAdmin = User::factory()->masterAdmin()->create();
        $legacyAdmin = User::factory()->admin()->create();
        $customerOwner = User::factory()->management()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($customerOwner, 'PT Pelanggan Jaya');

        // Non-Master Admins (including Company Admin & legacy Admin) MUST receive 403
        foreach ([$legacyAdmin, $customerOwner] as $blockedUser) {
            $this->actingAs($blockedUser)->get(route('master-admin.dashboard'))->assertForbidden();
            $this->actingAs($blockedUser)->get(route('master-admin.companies.index'))->assertForbidden();
            $this->actingAs($blockedUser)->get(route('master-admin.plans.index'))->assertForbidden();
            $this->actingAs($blockedUser)->get(route('master-admin.email-provider.index'))->assertForbidden();
            $this->actingAs($blockedUser)->get(route('master-admin.billing.index'))->assertForbidden();
            $this->actingAs($blockedUser)->get(route('master-admin.audit-logs.index'))->assertForbidden();
        }

        // Master Admin accesses all platform pages
        $this->actingAs($masterAdmin)->get(route('master-admin.dashboard'))->assertOk()->assertSee('Master Admin Dashboard');
        $this->actingAs($masterAdmin)->get(route('master-admin.companies.index'))->assertOk()->assertSee('PT Pelanggan Jaya');
        $this->actingAs($masterAdmin)->get(route('master-admin.companies.show', $company))->assertOk();
        $this->actingAs($masterAdmin)->get(route('master-admin.plans.index'))->assertOk();
        $this->actingAs($masterAdmin)->get(route('master-admin.billing.index'))->assertOk();
        $this->actingAs($masterAdmin)->get(route('master-admin.audit-logs.index'))->assertOk();

        // Suspend and re-activate company
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.companies.status', $company), [
                'action' => 'suspend',
                'reason' => 'Tagihan tertunggak',
            ])
            ->assertRedirect();
        $this->assertTrue($company->fresh()->isSuspended());

        $this->actingAs($masterAdmin)
            ->post(route('master-admin.companies.status', $company), ['action' => 'activate'])
            ->assertRedirect();
        $this->assertFalse($company->fresh()->isSuspended());

        // Email Provider configuration stores secret encrypted and NEVER exposes plaintext in UI
        $secretApiKey = 're_super_secret_key_never_render_12345';
        $this->actingAs($masterAdmin)
            ->put(route('master-admin.email-provider.update'), [
                'provider' => 'resend',
                'from_name' => 'SEO TRACKER Support',
                'from_address' => 'noreply@seotracker.test',
                'secret' => $secretApiKey,
                'is_enabled' => '1',
            ])
            ->assertRedirect();

        $this->assertSame($secretApiKey, app(EmailProviderConfigService::class)->decryptedSecret());

        $emailPage = $this->actingAs($masterAdmin)->get(route('master-admin.email-provider.index'));
        $emailPage->assertOk();
        $emailPage->assertSee('Tersimpan Terenkripsi');
        $emailPage->assertDontSee($secretApiKey);
    }

    public function test_company_admin_sees_company_management_without_developer_menus_and_manages_team_and_invitations(): void
    {
        app(SaasCatalogSeeder::class)->run();

        $companyAdmin = User::factory()->management()->create(['email' => 'owner@client.test']);
        $company = app(TenantContextService::class)->createCompanyForUser($companyAdmin, 'Client Corp');

        // Company Admin dashboard shows Company Management menu and ZERO developer/platform clutter
        $dashboard = $this->actingAs($companyAdmin)->get(route('dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('Company Management');
        $dashboard->assertSee('Team Members');
        $dashboard->assertSee('My Subscription');
        $dashboard->assertSee('Company Settings');
        $dashboard->assertDontSee('Master Admin Panel');
        $dashboard->assertDontSee('Operations');
        $dashboard->assertDontSee('Data Management');

        // Company Admin can manage websites, settings, subscription, team, and export JSON
        $this->actingAs($companyAdmin)->get(route('company.team.index'))->assertOk();
        $this->actingAs($companyAdmin)->get(route('company.subscription.index'))->assertOk();
        $this->actingAs($companyAdmin)->get(route('company.settings.edit'))->assertOk();
        $this->actingAs($companyAdmin)
            ->get(route('company.settings.export'))
            ->assertOk()
            ->assertJsonPath('company.name', 'Client Corp');

        // Invite team member
        $this->actingAs($companyAdmin)
            ->post(route('company.team.invite'), [
                'email' => 'staff@client.test',
                'role' => CompanyRole::SeoStaff->value,
            ])
            ->assertRedirect();

        $invitation = CompanyInvitation::query()->where('email', 'staff@client.test')->firstOrFail();
        $this->assertSame($company->id, $invitation->company_id);

        // Cannot demote the last active Company Admin
        $adminMembership = CompanyMembership::query()
            ->where('company_id', $company->id)
            ->where('user_id', $companyAdmin->id)
            ->firstOrFail();

        $this->actingAs($companyAdmin)
            ->patch(route('company.team.role', $adminMembership), ['role' => CompanyRole::Viewer->value])
            ->assertSessionHas('error');

        $this->assertSame(CompanyRole::CompanyAdmin, $adminMembership->fresh()->role);

        // Regular SEO Staff member in the same company is blocked (403) from Company Admin panel
        $staff = User::factory()->seoStaff()->create(['active_company_id' => $company->id]);
        CompanyMembership::query()->create([
            'company_id' => $company->id,
            'user_id' => $staff->id,
            'role' => CompanyRole::SeoStaff,
            'is_active' => true,
            'joined_at' => now(),
        ]);

        $this->actingAs($staff)->get(route('company.team.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('company.settings.edit'))->assertForbidden();
    }
}
