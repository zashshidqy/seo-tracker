<?php

namespace Tests\Feature;

use App\Enums\AuditStatus;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Audit;
use App\Models\SeoIssue;
use App\Models\User;
use App\Services\Dashboard\DashboardSummaryService;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2SecurityAndTenancyFixTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_master_admin_company_admin_is_blocked_from_system_monitoring(): void
    {
        $companyAdmin = User::factory()->create(['role' => UserRole::Management]);
        app(TenantContextService::class)->createCompanyForUser($companyAdmin, 'PT Customer Isolated');

        $this->actingAs($companyAdmin)->get(route('monitoring.index'))->assertForbidden();
    }

    public function test_dashboard_summary_service_enforces_strict_multi_tenant_isolation(): void
    {
        $ownerA = User::factory()->create(['role' => UserRole::Management]);
        $companyA = app(TenantContextService::class)->createCompanyForUser($ownerA, 'PT Tenant Alpha');

        $ownerB = User::factory()->create(['role' => UserRole::Management]);
        $companyB = app(TenantContextService::class)->createCompanyForUser($ownerB, 'PT Tenant Beta');

        $artA = Article::factory()->create([
            'company_id' => $companyA->id,
            'created_by' => $ownerA->id,
            'title' => 'Alpha Secret Strategy',
        ]);
        $auditA = Audit::factory()->create([
            'company_id' => $companyA->id,
            'article_id' => $artA->id,
            'user_id' => $ownerA->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 91.5,
        ]);
        SeoIssue::factory()->create([
            'company_id' => $companyA->id,
            'audit_id' => $auditA->id,
            'issue_key' => 'alpha_secret_issue',
            'severity' => IssueSeverity::Critical,
            'status' => IssueStatus::Open,
        ]);

        $summaryB = app(DashboardSummaryService::class)->getSummary($companyB, null);

        $this->assertSame(0, $summaryB['audit']['total_articles']);
        $this->assertSame(0, $summaryB['audit']['total_audits']);
        $this->assertSame(0, $summaryB['audit']['open_issues_total']);
        $this->assertNull($summaryB['audit']['average_score']);
        $this->assertTrue($summaryB['audit']['recent_audits']->isEmpty());
    }

    public function test_onboarding_backend_blocks_skipping_step_2_plan_selection(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Management,
            'email_verified_at' => now(),
        ]);
        $company = app(TenantContextService::class)->createCompanyForUser($user, 'PT No Plan Yet');
        // Explicitly remove any auto-attached subscription if present to test Step 2 prerequisite
        $company->subscriptions()->delete();

        $response = $this->actingAs($user)->post(route('onboarding.website.store'), [
            'name' => 'Bypass Site',
            'base_url' => 'https://bypass.example.test',
            'platform' => 'wordpress',
        ]);

        $response->assertRedirect(route('onboarding.index'));
        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('websites', ['domain' => 'bypass.example.test']);
    }
}
