<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class V2NavigationAndDesignSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_mobile_nav_includes_support_tickets_and_hides_platform_internals_for_customers(): void
    {
        $owner = User::factory()->management()->create();
        app(TenantContextService::class)->createCompanyForUser($owner, 'PT Clean Nav');

        $response = $this->actingAs($owner)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee(route('support-tickets.index'));
        $response->assertSee('Support Tickets');
        $response->assertDontSee('Master Admin Panel');
        $response->assertDontSee('Data Management');
        $response->assertDontSee('Operations');
    }

    public function test_master_admin_mobile_sheet_has_complete_parity_and_respects_platform_capabilities(): void
    {
        $platformAdmin = User::factory()->masterAdmin()->create(['platform_role' => 'platform_admin']);
        $res = $this->actingAs($platformAdmin)->get(route('master-admin.dashboard'));
        $res->assertOk();
        $res->assertSee('Customer Leads');
        $res->assertSee('Support Tickets');
        $res->assertSee('Trial &amp; IP Anti-Abuse', false);
        $res->assertSee('Google Integration');
        $res->assertSee('SERP &amp; Free Discovery', false);
        $res->assertSee('Account &amp; MFA', false);

        // Support agent sees Tickets & Leads, NOT Plans or Integrations in sidebar/mobile sheet
        $supportAgent = User::factory()->masterAdmin()->create(['platform_role' => 'support_agent']);
        $agentRes = $this->actingAs($supportAgent)->get(route('master-admin.dashboard'));
        $agentRes->assertOk();
        $agentRes->assertSee('Support Tickets');
        $agentRes->assertSee('Customer Leads');
        $agentRes->assertDontSee('Plans &amp; Add-ons', false);
        $agentRes->assertDontSee('Email Configuration');
        $agentRes->assertDontSee('SERP &amp; Free Discovery', false);
    }

    public function test_design_system_v2_stylesheet_and_vite_build_manifest_exist(): void
    {
        $this->assertFileExists(resource_path('css/design-system-v2.css'));
        $this->assertFileExists(public_path('build/manifest.json'));
    }
}
