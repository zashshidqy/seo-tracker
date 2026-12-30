<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Enums\WebsitePlatform;
use App\Models\AddOn;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Website;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Tenancy\TenantContextService;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaasSubscriptionAddOnOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guided_onboarding_creates_company_starts_free_trial_blocks_internal_plan_and_adds_website(): void
    {
        app(SaasCatalogSeeder::class)->run();

        $user = User::factory()->management()->create();

        // Step 1: Create Company
        $this->actingAs($user)
            ->post(route('onboarding.company.store'), [
                'company_name' => 'Startup SEO Nusantara',
                'billing_email' => 'billing@nusantara.test',
                'timezone' => 'Asia/Jakarta',
            ])
            ->assertRedirect(route('onboarding.index'));

        $user->refresh();
        $this->assertNotNull($user->active_company_id);

        // Security: External customer MUST NOT be able to self-select Internal Plan
        $this->actingAs($user)
            ->post(route('onboarding.plan.select'), ['plan_code' => 'internal'])
            ->assertSessionHas('error');

        // Step 2: Select Free Trial
        $this->actingAs($user)
            ->post(route('onboarding.plan.select'), ['plan_code' => 'free_trial'])
            ->assertRedirect(route('onboarding.index'));

        $company = $user->activeCompany()->firstOrFail();
        $sub = app(CompanyEntitlementService::class)->resolveForCompany($company);
        $this->assertNotNull($sub);
        $this->assertSame(SubscriptionStatus::Trial, $sub->status);
        $this->assertNotNull($sub->trial_ends_at);

        // Step 3: Add First Website
        $this->actingAs($user)
            ->post(route('onboarding.website.store'), [
                'name' => 'Nusantara Blog',
                'base_url' => 'https://nusantara-blog.example.com',
                'platform' => WebsitePlatform::WordPress->value,
            ])
            ->assertRedirect();

        $website = Website::query()->where('company_id', $company->id)->firstOrFail();
        $this->assertSame('nusantara-blog.example.com', $website->domain);
        $this->assertNotNull($company->fresh()->onboarding_completed_at);
    }

    public function test_commercial_plan_zero_price_guard_addons_stack_limits_and_downgrade_preserves_data(): void
    {
        app(SaasCatalogSeeder::class)->run();

        $masterAdmin = User::factory()->masterAdmin()->create();
        $starter = SubscriptionPlan::query()->where('code', 'starter')->firstOrFail();
        $growth = SubscriptionPlan::query()->where('code', 'growth')->firstOrFail();
        $extraWebAddon = AddOn::query()->where('code', 'extra_website')->firstOrFail();

        // Safety guard: cannot activate commercial paid plan with IDR 0 price
        $this->actingAs($masterAdmin)
            ->put(route('master-admin.plans.update', $starter), [
                'name' => 'Starter',
                'price_amount' => 0,
                'trial_days' => 14,
                'max_websites' => 1,
                'max_users' => 2,
                'max_crawls_per_month' => 50,
                'ai_credits_monthly' => 50,
                'status' => 'active',
            ])
            ->assertSessionHas('error');
        $this->assertSame('draft', $starter->fresh()->status);

        // Activating with a real IDR price succeeds
        $this->actingAs($masterAdmin)
            ->put(route('master-admin.plans.update', $starter), [
                'name' => 'Starter',
                'price_amount' => 199000,
                'trial_days' => 14,
                'max_websites' => 1,
                'max_users' => 2,
                'max_crawls_per_month' => 50,
                'ai_credits_monthly' => 50,
                'status' => 'active',
            ])
            ->assertSessionHas('status');
        $this->assertSame('active', $starter->fresh()->status);

        // Assign Starter (max_websites=1) to company, then stack 2x Additional Website add-on (+2) => effective limit = 3
        $owner = User::factory()->management()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($owner, 'PT Scaling Tech');
        $entitlements = app(CompanyEntitlementService::class);

        $entitlements->assignCompanySubscription($company, $starter, SubscriptionStatus::Active, $masterAdmin);
        $this->assertSame(1, $entitlements->effectiveLimit($company, 'max_websites'));

        $this->actingAs($masterAdmin)
            ->post(route('master-admin.companies.add-ons', $company), [
                'add_on_id' => $extraWebAddon->id,
                'quantity' => 2,
                'duration_days' => 30,
            ])
            ->assertRedirect();

        $this->assertSame(3, $entitlements->effectiveLimit($company, 'max_websites'));

        // Create 2 websites and check downgrade impact to Starter (1 website) — warns honestly & NEVER deletes data
        Website::query()->create([
            'company_id' => $company->id,
            'name' => 'Site 1',
            'domain' => 'site1.scaling.test',
            'base_url' => 'https://site1.scaling.test',
            'platform' => WebsitePlatform::WordPress,
            'created_by' => $owner->id,
        ]);
        Website::query()->create([
            'company_id' => $company->id,
            'name' => 'Site 2',
            'domain' => 'site2.scaling.test',
            'base_url' => 'https://site2.scaling.test',
            'platform' => WebsitePlatform::WordPress,
            'created_by' => $owner->id,
        ]);

        $impacts = $entitlements->evaluateDowngradeImpacts($company, $starter);
        $this->assertNotEmpty($impacts);
        $this->assertSame(2, $company->websites()->count());

        // Record verified manual payment -> shows in verified revenue
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.companies.payments', $company), [
                'amount' => 199000,
                'billing_cycle' => 'monthly',
                'provider_reference' => 'TRX-VERIFY-001',
            ])
            ->assertRedirect();

        $this->assertSame(199000, (int) Payment::query()->where('status', 'verified')->sum('amount'));
        $this->assertNotNull($growth);
    }
}
