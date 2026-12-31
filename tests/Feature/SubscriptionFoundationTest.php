<?php

namespace Tests\Feature;

use App\Enums\SubscriptionMode;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\PaymentGatewayInterface;
use App\Services\Subscriptions\SubscriptionEntitlementService;
use App\Services\Subscriptions\SubscriptionSettingsService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_mode_commercial_mode_trial_expiry_data_retention_and_entitlements(): void
    {
        $this->seed(SubscriptionPlanSeeder::class);

        $admin = User::factory()->masterAdmin()->create();
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $customer = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $entitlement = app(SubscriptionEntitlementService::class);
        $settings = app(SubscriptionSettingsService::class);

        // 1. Default Internal Mode allows features without requiring payment/trial
        $this->assertSame(SubscriptionMode::Internal, $entitlement->mode());
        $this->assertTrue($entitlement->canUseFeature($staff, 'ai_assistant')['allowed']);

        // Payment gateway stays safely disabled (no dummy transactions)
        $gateway = app(PaymentGatewayInterface::class);
        $this->assertFalse($gateway->isEnabled());

        // 2. Switch to Commercial Mode with configurable trial duration
        $settings->update(SubscriptionMode::Commercial, 7);
        $this->assertSame(SubscriptionMode::Commercial, $entitlement->mode());
        $this->assertSame(7, $settings->defaultTrialDays());

        // Customer without subscription is blocked in Commercial Mode
        $this->assertFalse($entitlement->canUseFeature($customer, 'ai_assistant')['allowed']);

        // 3. Internal Exemption granted by Admin bypasses payment/trial in Commercial Mode
        $internalPlan = SubscriptionPlan::query()->where('code', 'internal')->firstOrFail();
        $entitlement->assignSubscription(
            targetUser: $staff,
            plan: $internalPlan,
            status: SubscriptionStatus::Internal,
            actor: $admin,
            isInternalExempt: true,
        );
        $this->assertTrue($entitlement->canUseFeature($staff, 'ai_assistant')['allowed']);
        $this->assertTrue($entitlement->checkUsageLimit($staff, 'max_websites', 50)['allowed']);

        // 4. Trial plan assigned -> grants access & enforces usage limits
        $trialPlan = SubscriptionPlan::query()->where('code', 'trial')->firstOrFail();
        $sub = $entitlement->assignSubscription(
            targetUser: $customer,
            plan: $trialPlan,
            status: SubscriptionStatus::Trial,
            actor: $admin,
            trialDays: 7,
        );
        $this->assertTrue($entitlement->canUseFeature($customer, 'multi_website')['allowed']);
        $this->assertTrue($entitlement->checkUsageLimit($customer, 'max_websites', 1)['allowed']);
        $this->assertFalse($entitlement->checkUsageLimit($customer, 'max_websites', 2)['allowed']);

        // 5. Trial expires -> access restricted, but customer data MUST NOT be deleted
        $article = Article::factory()->create(['created_by' => $customer->id]);
        $sub->update(['trial_ends_at' => now()->subMinute()]);

        $afterExpiry = $entitlement->canUseFeature($customer, 'multi_website');
        $this->assertFalse($afterExpiry['allowed']);
        $this->assertSame(SubscriptionStatus::Expired->value, $afterExpiry['status']);
        $this->assertDatabaseHas('articles', ['id' => $article->id, 'deleted_at' => null]);

        // 6. Suspended status blocks access cleanly
        $basicPlan = SubscriptionPlan::query()->where('code', 'basic')->firstOrFail();
        $entitlement->assignSubscription($customer, $basicPlan, SubscriptionStatus::Suspended, $admin);
        $this->assertFalse($entitlement->canUseFeature($customer, 'reports_export')['allowed']);

        // 7. Upgrade to Active Basic restores access
        $entitlement->assignSubscription($customer, $basicPlan, SubscriptionStatus::Active, $admin);
        $this->assertTrue($entitlement->canUseFeature($customer, 'reports_export')['allowed']);
    }

    public function test_admin_subscription_routes_enforce_admin_only_authorization(): void
    {
        $this->seed(SubscriptionPlanSeeder::class);

        $admin = User::factory()->masterAdmin()->create();
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $management = User::factory()->create(['role' => UserRole::Management, 'is_active' => true]);

        foreach ([$staff, $management] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get(route('admin.subscriptions.index'))->assertForbidden();
            $this->actingAs($nonAdmin)->put(route('admin.subscriptions.settings.update'), [
                'subscription_mode' => SubscriptionMode::Commercial->value,
                'default_trial_days' => 14,
            ])->assertForbidden();
        }

        $this->actingAs($admin)
            ->get(route('admin.subscriptions.index'))
            ->assertOk()
            ->assertSee('Subscription Foundation');

        $this->actingAs($admin)
            ->post(route('admin.subscriptions.plans.store'), [
                'name' => 'Agency Plus',
                'price_amount' => 750000,
                'currency' => 'IDR',
                'duration_days' => 30,
                'trial_days' => 14,
                'max_websites' => 15,
            ])
            ->assertRedirect(route('admin.subscriptions.index'));

        $this->assertDatabaseHas('subscription_plans', ['name' => 'Agency Plus', 'max_websites' => 15]);
    }
}
