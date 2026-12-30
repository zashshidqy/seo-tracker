<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\UserRole;
use App\Enums\WebsitePlatform;
use App\Models\ActivityLog;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Models\Website;
use App\Services\Tenancy\TenantContextService;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Revision2UxAndAdminSeparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_admin_login_redirects_directly_to_master_admin_console_while_customers_go_to_dashboard(): void
    {
        $masterAdmin = User::factory()->masterAdmin()->create([
            'email' => 'owner@platform.test',
            'password' => 'MasterPass#2026',
        ]);

        $this->post(route('login.store'), [
            'email' => 'owner@platform.test',
            'password' => 'MasterPass#2026',
        ])->assertRedirect(route('master-admin.dashboard'));

        $this->post(route('logout'));

        $customer = User::factory()->management()->create([
            'email' => 'client@company.test',
            'password' => 'ClientPass#2026',
        ]);

        $this->post(route('login.store'), [
            'email' => 'client@company.test',
            'password' => 'ClientPass#2026',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_master_admin_console_has_dedicated_layout_routes_and_blocks_all_four_company_roles(): void
    {
        app(SaasCatalogSeeder::class)->run();

        $masterAdmin = User::factory()->masterAdmin()->create();
        $companyAdmin = User::factory()->management()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($companyAdmin, 'PT Uji Role');

        $management = User::factory()->management()->create(['active_company_id' => $company->id]);
        $staff = User::factory()->seoStaff()->create(['active_company_id' => $company->id]);
        $viewer = User::factory()->create(['role' => UserRole::Viewer, 'active_company_id' => $company->id]);

        foreach ([
            [$management, CompanyRole::Management],
            [$staff, CompanyRole::SeoStaff],
            [$viewer, CompanyRole::Viewer],
        ] as [$member, $cRole]) {
            CompanyMembership::query()->create([
                'company_id' => $company->id,
                'user_id' => $member->id,
                'role' => $cRole,
                'is_active' => true,
                'joined_at' => now(),
            ]);
        }

        $masterRoutes = [
            route('master-admin.dashboard'),
            route('master-admin.companies.index'),
            route('master-admin.companies.show', $company),
            route('master-admin.directory.index'),
            route('master-admin.directory.index', ['tab' => 'websites']),
            route('master-admin.plans.index'),
            route('master-admin.billing.index'),
            route('master-admin.email-provider.index'),
            route('master-admin.platform.index'),
            route('master-admin.system.index'),
            route('master-admin.audit-logs.index'),
            route('master-admin.account.index'),
        ];

        // Master Admin accesses every Console screen with dedicated dark-slate shell
        foreach ($masterRoutes as $url) {
            $res = $this->actingAs($masterAdmin)->get($url);
            $res->assertOk();
            $res->assertSee('MASTER ADMIN CONSOLE');
            $res->assertSee('ma-sidebar', false);
        }

        // All 4 company roles (Company Admin, Management, SEO Staff, Viewer) strictly blocked 403
        foreach ([$companyAdmin, $management, $staff, $viewer] as $nonMaster) {
            foreach ($masterRoutes as $url) {
                $this->actingAs($nonMaster)->get($url)->assertForbidden();
            }
        }
    }

    public function test_controlled_support_access_requires_reason_logs_audit_shows_banner_and_exits_cleanly(): void
    {
        $masterAdmin = User::factory()->masterAdmin()->create();
        $owner = User::factory()->management()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($owner, 'PT Support Target');

        // Missing reason is rejected
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.companies.support-enter', $company), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        // Valid reason enters Controlled Support Mode & records immutable platform audit log
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.companies.support-enter', $company), [
                'reason' => 'Tiket #882 bantu cek verifikasi website',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertTrue(
            ActivityLog::query()
                ->where('action', 'master_admin.support_access_started')
                ->where('company_id', $company->id)
                ->where('is_platform_event', true)
                ->exists()
        );

        // Customer Dashboard displays unmistakable Controlled Support Mode banner + exit button
        $dashboard = $this->actingAs($masterAdmin)->get(route('dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('Mode Support Master Admin Aktif');
        $dashboard->assertSee('PT Support Target');
        $dashboard->assertSee('Tiket #882 bantu cek verifikasi website');

        // Exit Support Mode returns to Master Admin Console and logs exit event
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.support-exit'))
            ->assertRedirect(route('master-admin.companies.show', $company));

        $this->assertTrue(
            ActivityLog::query()
                ->where('action', 'master_admin.support_access_ended')
                ->where('company_id', $company->id)
                ->where('is_platform_event', true)
                ->exists()
        );
    }

    public function test_customer_dashboard_shows_real_action_items_and_seo_tools_hub_and_viewer_is_read_only(): void
    {
        $owner = User::factory()->management()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($owner, 'PT Action Flow');

        $website = Website::query()->create([
            'company_id' => $company->id,
            'name' => 'Action Flow Web',
            'domain' => 'actionflow.example.com',
            'base_url' => 'https://actionflow.example.com',
            'platform' => WebsitePlatform::WordPress,
            'created_by' => $owner->id,
        ]);

        // Dashboard renders "Yang Perlu Dilakukan" with actionable verification & GSC CTAs
        $dash = $this->actingAs($owner)->get(route('dashboard'));
        $dash->assertOk();
        $dash->assertSee('Yang Perlu Dilakukan');
        $dash->assertSee('Verifikasi kepemilikan Action Flow Web');
        $dash->assertSee('Hubungkan Google Search Console');

        // Website detail clearly separates Website Connection vs Google Search Console
        $this->actingAs($owner)->get(route('websites.show', $website))
            ->assertOk()
            ->assertSee('Bagian A — Website Connection')
            ->assertSee('Bagian B — Google Search Console');

        // Dedicated SEO Tools Hub page renders clear tool cards
        $this->actingAs($owner)->get(route('seo-tools.index'))
            ->assertOk()
            ->assertSee('SEO Checker')
            ->assertSee('SEO Issues')
            ->assertSee('Keyword Inventory');

        // Viewer role can read dashboard & SEO tools, but is forbidden from mutating articles or company team
        $viewer = User::factory()->create(['role' => UserRole::Viewer, 'active_company_id' => $company->id]);
        CompanyMembership::query()->create([
            'company_id' => $company->id,
            'user_id' => $viewer->id,
            'role' => CompanyRole::Viewer,
            'is_active' => true,
            'joined_at' => now(),
        ]);

        $this->actingAs($viewer)->get(route('dashboard'))->assertOk();
        $this->actingAs($viewer)->get(route('seo-tools.index'))->assertOk();
        $this->actingAs($viewer)->get(route('articles.create'))->assertForbidden();
        $this->actingAs($viewer)->get(route('company.team.index'))->assertForbidden();
    }
}
