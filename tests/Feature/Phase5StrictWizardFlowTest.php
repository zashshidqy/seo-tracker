<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Website;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase5StrictWizardFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_wizard_component_renders_strictly_non_clickable_step_indicators_with_back_and_next(): void
    {
        $master = User::factory()->masterAdmin()->create();

        $res = $this->actingAs($master)->get(route('master-admin.plans.create'));
        $res->assertOk();
        $res->assertSee('saas-wizard-stepper-static', false);
        $res->assertDontSee('class="saas-wizard-stepper-btn"', false);
        $res->assertSee('data-wizard-back', false);
        $res->assertSee('data-wizard-next', false);
    }

    public function test_website_setup_wizard_renders_non_clickable_step_indicators(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Management]);
        $company = app(TenantContextService::class)->createCompanyForUser($owner, 'PT Step Flow');
        $website = Website::query()->create([
            'company_id' => $company->id,
            'created_by' => $owner->id,
            'name' => 'Step Site',
            'domain' => 'stepsite.example.test',
            'base_url' => 'https://stepsite.example.test',
            'platform' => 'wordpress',
            'is_active' => true,
        ]);

        $res = $this->actingAs($owner)->get(route('websites.show', ['website' => $website, 'step' => 2]));
        $res->assertOk();
        $res->assertSee('saas-wizard-stepper-static', false);
        $res->assertSee('Back');
        $res->assertSee('Next');
    }

    public function test_wizard_draft_backend_enforces_sequential_step_order_and_allows_back_navigation(): void
    {
        $master = User::factory()->masterAdmin()->create();

        // Step 1 saved cleanly
        $this->actingAs($master)
            ->putJson(route('wizard-drafts.upsert', ['wizardKey' => 'strict_order_demo']), [
                'current_step' => 1,
                'payload' => ['name' => 'Plan One'],
            ])
            ->assertOk();

        // Attempting to jump directly from Step 1 -> Step 3 MUST be rejected by backend (422)
        $this->actingAs($master)
            ->putJson(route('wizard-drafts.upsert', ['wizardKey' => 'strict_order_demo']), [
                'current_step' => 3,
                'previous_step' => 1,
                'payload' => ['name' => 'Plan One'],
            ])
            ->assertStatus(422)
            ->assertJson(['saved' => false]);

        // Sequential Step 1 -> Step 2 succeeds
        $this->actingAs($master)
            ->putJson(route('wizard-drafts.upsert', ['wizardKey' => 'strict_order_demo']), [
                'current_step' => 2,
                'previous_step' => 1,
                'payload' => ['name' => 'Plan One', 'price_amount' => '100000'],
            ])
            ->assertOk()
            ->assertJson(['saved' => true, 'current_step' => 2]);

        // Navigating Back Step 2 -> Step 1 preserves payload cleanly
        $this->actingAs($master)
            ->putJson(route('wizard-drafts.upsert', ['wizardKey' => 'strict_order_demo']), [
                'current_step' => 1,
                'previous_step' => 2,
                'payload' => ['name' => 'Plan One', 'price_amount' => '100000'],
            ])
            ->assertOk()
            ->assertJson(['saved' => true, 'current_step' => 1]);
    }
}
