<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AddOn;
use App\Models\Company;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Website;
use App\Models\WizardDraft;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StepByStepWizardAndNavigationTest extends TestCase
{
    use RefreshDatabase;

    private function createMasterAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::Admin,
            'is_master_admin' => true,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_wizard_drafts_persist_strip_secrets_and_are_strictly_user_isolated(): void
    {
        $userA = $this->createMasterAdmin();
        $userB = User::factory()->create([
            'role' => UserRole::SeoStaff,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Save draft as User A (including sensitive keys that MUST be stripped)
        $this->actingAs($userA)
            ->putJson(route('wizard-drafts.upsert', ['wizardKey' => 'master_plan_create']), [
                'current_step' => 3,
                'payload' => [
                    'name' => 'Draft Agency Plan',
                    'price_amount' => '450000',
                    'password' => 'should-never-be-saved',
                    'api_key' => 'secret-123',
                ],
            ])
            ->assertOk()
            ->assertJson(['saved' => true, 'current_step' => 3]);

        $draft = WizardDraft::forUser($userA, 'master_plan_create');
        $this->assertNotNull($draft);
        $this->assertSame(3, $draft->current_step);
        $this->assertSame('Draft Agency Plan', $draft->payload['name']);
        $this->assertArrayNotHasKey('password', $draft->payload);
        $this->assertArrayNotHasKey('api_key', $draft->payload);

        // User B cannot see User A's draft
        $this->actingAs($userB)
            ->getJson(route('wizard-drafts.show', ['wizardKey' => 'master_plan_create']))
            ->assertOk()
            ->assertJson(['exists' => false]);

        // Refreshing Create Plan wizard restores User A's saved step & value
        $this->actingAs($userA)
            ->get(route('master-admin.plans.create'))
            ->assertOk()
            ->assertSee('data-wizard-initial-step="3"', false)
            ->assertSee('Draft Agency Plan')
            ->assertSee('Draft tersimpan sebelumnya telah dimuat otomatis');

        // Deleting draft clears it cleanly
        $this->actingAs($userA)
            ->deleteJson(route('wizard-drafts.destroy', ['wizardKey' => 'master_plan_create']))
            ->assertOk()
            ->assertJson(['deleted' => true]);

        $this->assertNull(WizardDraft::forUser($userA, 'master_plan_create'));
    }

    public function test_plans_and_addons_step_by_step_wizards_create_edit_and_clear_drafts(): void
    {
        $this->seed(SaasCatalogSeeder::class);
        $master = $this->createMasterAdmin();

        // Plans catalog renders tabs & single primary CTA per tab
        $this->actingAs($master)
            ->get(route('master-admin.plans.index'))
            ->assertOk()
            ->assertSee('Create Plan')
            ->assertSee('Plans (');

        $this->actingAs($master)
            ->get(route('master-admin.plans.index', ['tab' => 'add-ons']))
            ->assertOk()
            ->assertSee('Create Add-on');

        // Plan create wizard displays grouped feature categories & 5 steps
        $this->actingAs($master)
            ->get(route('master-admin.plans.create'))
            ->assertOk()
            ->assertSee('Basic Information')
            ->assertSee('Pricing')
            ->assertSee('Usage Limits')
            ->assertSee('Core SEO &amp; Content', false)
            ->assertSee('Search Performance &amp; Keywords', false)
            ->assertSee('Create Plan');

        // Seed a draft to confirm final submit clears it automatically
        WizardDraft::query()->create([
            'user_id' => $master->id,
            'wizard_key' => 'master_plan_create',
            'current_step' => 4,
            'payload' => ['name' => 'Scale Wizard'],
        ]);

        // Final submit creates Plan and clears draft
        $this->actingAs($master)
            ->post(route('master-admin.plans.store'), [
                'name' => 'Scale Wizard',
                'code' => 'scale_wizard',
                'description' => 'Untuk tim SEO skala besar.',
                'billing_cycle' => 'monthly',
                'price_amount' => 799000,
                'annual_price_amount' => 7990000,
                'trial_days' => 14,
                'max_websites' => 10,
                'max_users' => 15,
                'max_crawls_per_month' => 500,
                'ai_credits_monthly' => 500,
                'history_retention_days' => 365,
                'status' => 'active',
                'features_submitted' => '1',
                'features' => ['seo_checker', 'search_performance', 'ai_assistant'],
            ])
            ->assertRedirect(route('master-admin.plans.index', ['tab' => 'plans']));

        $plan = SubscriptionPlan::query()->where('code', 'scale_wizard')->firstOrFail();
        $this->assertSame('active', $plan->status);
        $this->assertNull(WizardDraft::forUser($master, 'master_plan_create'));

        // Edit Plan wizard loads existing data
        $this->actingAs($master)
            ->get(route('master-admin.plans.edit', $plan))
            ->assertOk()
            ->assertSee('Edit Plan — Scale Wizard')
            ->assertSee('799000');

        // Add-on create wizard marks Step 3 as optional & creates add-on cleanly
        $this->actingAs($master)
            ->get(route('master-admin.add-ons.create'))
            ->assertOk()
            ->assertSee('Availability &amp; Entitlements', false)
            ->assertSee('data-wizard-optional="1"', false);

        $this->actingAs($master)
            ->post(route('master-admin.add-ons.store'), [
                'name' => 'Extra 3 Websites',
                'category' => 'capacity',
                'billing_cycle' => 'monthly',
                'price_amount' => 150000,
                'entitlement_key' => 'max_websites',
                'entitlement_increment' => 3,
                'status' => 'active',
            ])
            ->assertRedirect(route('master-admin.plans.index', ['tab' => 'add-ons']));

        $addOn = AddOn::query()->where('name', 'Extra 3 Websites')->firstOrFail();
        $this->assertSame('active', $addOn->status);

        $this->actingAs($master)
            ->get(route('master-admin.add-ons.edit', $addOn))
            ->assertOk()
            ->assertSee('Edit Add-on — Extra 3 Websites');
    }

    public function test_add_company_wizard_and_website_wizard_work_end_to_end(): void
    {
        $this->seed(SaasCatalogSeeder::class);
        $master = $this->createMasterAdmin();
        $starterPlan = SubscriptionPlan::query()->where('code', 'starter')->firstOrFail();

        // Add Company Wizard
        $this->actingAs($master)
            ->get(route('master-admin.companies.create'))
            ->assertOk()
            ->assertSee('Add New Company')
            ->assertSee('Company Info')
            ->assertSee('Plan &amp; Billing', false);

        $this->actingAs($master)
            ->post(route('master-admin.companies.store'), [
                'name' => 'PT Maju Bersama',
                'billing_email' => 'finance@majubersama.co.id',
                'workspace_type' => 'commercial',
                'subscription_plan_id' => $starterPlan->id,
                'subscription_status' => 'trial',
                'billing_cycle' => 'monthly',
                'duration_days' => 14,
            ])
            ->assertRedirect();

        $company = Company::query()->where('name', 'PT Maju Bersama')->firstOrFail();
        $this->assertFalse((bool) $company->is_internal);

        // Website Create Wizard & Unified 4-Step Website Setup Flow
        $this->actingAs($master)
            ->get(route('websites.create'))
            ->assertOk()
            ->assertSee('Tambah Website')
            ->assertSee('Langkah 1 dari 4 — Informasi Website')
            ->assertSee('Website mana yang ingin Anda kelola?');

        $this->actingAs($master)
            ->post(route('websites.store'), [
                'name' => 'Portal Maju',
                'base_url' => 'https://majubersama.co.id',
                'platform' => 'wordpress',
                'gsc_property_type' => 'url_prefix',
                'seo_plugin' => 'yoast',
            ])
            ->assertRedirect();

        $website = Website::query()->where('domain', 'majubersama.co.id')->firstOrFail();

        // Each unified setup step shows only its focused panel
        $this->actingAs($master)
            ->get(route('websites.show', ['website' => $website, 'step' => 'verify']))
            ->assertOk()
            ->assertSee('Langkah 2 dari 4 — Verifikasi Website');

        $this->actingAs($master)
            ->get(route('websites.show', ['website' => $website, 'step' => 'gsc']))
            ->assertOk()
            ->assertSee('Langkah 3 dari 4 — Google Search Console');

        $this->actingAs($master)
            ->get(route('websites.show', ['website' => $website, 'step' => 'analyze']))
            ->assertOk()
            ->assertSee('Langkah 4 dari 4 — Crawling &amp; Review', false);
    }

    public function test_email_provider_wizard_internal_workspace_tabs_and_non_master_guards(): void
    {
        $master = $this->createMasterAdmin();
        $staff = User::factory()->create([
            'role' => UserRole::SeoStaff,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Email provider 3-step wizard and tabs
        $this->actingAs($master)
            ->get(route('master-admin.email-provider.index'))
            ->assertOk()
            ->assertSee('Provider &amp; Sender', false)
            ->assertSee('Server / API Credentials');

        $this->actingAs($master)
            ->get(route('master-admin.email-provider.index', ['tab' => 'test']))
            ->assertOk()
            ->assertSee('Test Koneksi Provider');

        // Internal Workspace tabs
        $this->actingAs($master)
            ->get(route('master-admin.internal-workspace.index', ['tab' => 'users']))
            ->assertOk()
            ->assertSee('Internal Workspace');

        // Non-Master Admin strictly forbidden from Master Admin wizards
        $this->actingAs($staff)->get(route('master-admin.plans.create'))->assertForbidden();
        $this->actingAs($staff)->get(route('master-admin.add-ons.create'))->assertForbidden();
        $this->actingAs($staff)->get(route('master-admin.companies.create'))->assertForbidden();
    }
}
