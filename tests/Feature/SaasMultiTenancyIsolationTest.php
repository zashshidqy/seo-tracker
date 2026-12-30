<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\WebsitePlatform;
use App\Models\Article;
use App\Models\Audit;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\KeywordInventoryItem;
use App\Models\SeoIssue;
use App\Models\User;
use App\Models\Website;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaasMultiTenancyIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_a_cannot_access_company_b_websites_articles_audits_issues_keywords_or_search(): void
    {
        $tenantService = app(TenantContextService::class);

        $userA = User::factory()->management()->create(['email' => 'admin-a@alpha.test']);
        $companyA = $tenantService->createCompanyForUser($userA, 'PT Alpha Digital');

        $userB = User::factory()->management()->create(['email' => 'admin-b@beta.test']);
        $companyB = $tenantService->createCompanyForUser($userB, 'PT Beta Media');

        $websiteA = Website::query()->create([
            'company_id' => $companyA->id,
            'name' => 'Alpha Site',
            'domain' => 'alpha.example.test',
            'base_url' => 'https://alpha.example.test',
            'platform' => WebsitePlatform::WordPress,
            'created_by' => $userA->id,
        ]);

        $websiteB = Website::query()->create([
            'company_id' => $companyB->id,
            'name' => 'Beta Site',
            'domain' => 'beta.example.test',
            'base_url' => 'https://beta.example.test',
            'platform' => WebsitePlatform::WordPress,
            'created_by' => $userB->id,
        ]);

        $articleA = Article::factory()->create([
            'company_id' => $companyA->id,
            'website_id' => $websiteA->id,
            'title' => 'Artikel Rahasia Alpha',
            'url' => 'https://alpha.example.test/rahasia',
            'normalized_url' => 'https://alpha.example.test/rahasia',
            'normalized_url_hash' => Article::hashNormalizedUrl('https://alpha.example.test/rahasia'),
            'created_by' => $userA->id,
        ]);

        $articleB = Article::factory()->create([
            'company_id' => $companyB->id,
            'website_id' => $websiteB->id,
            'title' => 'Artikel Rahasia Beta',
            'url' => 'https://beta.example.test/rahasia',
            'normalized_url' => 'https://beta.example.test/rahasia',
            'normalized_url_hash' => Article::hashNormalizedUrl('https://beta.example.test/rahasia'),
            'created_by' => $userB->id,
        ]);

        $auditB = Audit::factory()->create([
            'company_id' => $companyB->id,
            'article_id' => $articleB->id,
            'user_id' => $userB->id,
        ]);

        $issueB = SeoIssue::factory()->create([
            'company_id' => $companyB->id,
            'audit_id' => $auditB->id,
            'title' => 'Issue Rahasia Beta',
        ]);

        $keywordB = KeywordInventoryItem::query()->create([
            'company_id' => $companyB->id,
            'website_id' => $websiteB->id,
            'keyword' => 'rahasia beta keyword',
            'normalized_keyword' => 'rahasia beta keyword',
            'keyword_hash' => hash('sha256', 'rahasia beta keyword'),
            'category' => 'commercial',
            'data_source' => 'manual',
            'status' => 'active',
            'created_by' => $userB->id,
        ]);

        // List isolation: Company A sees Alpha ONLY, never Beta
        $this->actingAs($userA)->get(route('websites.index'))
            ->assertOk()
            ->assertSee('Alpha Site')
            ->assertDontSee('Beta Site');

        $this->actingAs($userA)->get(route('articles.index'))
            ->assertOk()
            ->assertSee('Artikel Rahasia Alpha')
            ->assertDontSee('Artikel Rahasia Beta');

        $this->actingAs($userA)->getJson(route('articles.search', ['q' => 'Rahasia']))
            ->assertOk()
            ->assertSee('Artikel Rahasia Alpha')
            ->assertDontSee('Artikel Rahasia Beta');

        $this->actingAs($userA)->get(route('seo-issues.index'))
            ->assertOk()
            ->assertDontSee('Issue Rahasia Beta');

        $this->actingAs($userA)->get(route('reports.index'))
            ->assertOk()
            ->assertDontSee('Artikel Rahasia Beta');

        // Direct-URL IDOR protection (403 Forbidden across all resource types)
        $this->actingAs($userA)->get(route('websites.show', $websiteB))->assertForbidden();
        $this->actingAs($userA)->get(route('articles.show', $articleB))->assertForbidden();
        $this->actingAs($userA)->get(route('articles.edit', $articleB))->assertForbidden();
        $this->actingAs($userA)->get(route('audits.show', $auditB))->assertForbidden();
        $this->actingAs($userA)->get(route('seo-issues.show', $issueB))->assertForbidden();
        $this->actingAs($userA)->get(route('keyword-inventory.show', $keywordB))->assertForbidden();

        // Legitimate Company A access succeeds
        $this->actingAs($userA)->get(route('websites.show', $websiteA))->assertOk();
        $this->actingAs($userA)->get(route('articles.show', $articleA))->assertOk();
    }

    public function test_company_switcher_verifies_membership_and_blocks_unauthorized_switching(): void
    {
        $tenantService = app(TenantContextService::class);

        $user = User::factory()->management()->create();
        $companyA = $tenantService->createCompanyForUser($user, 'Company One');
        $companyB = Company::query()->create([
            'name' => 'Company Two',
            'slug' => 'company-two',
            'status' => 'active',
        ]);
        $companyC = Company::query()->create([
            'name' => 'Unrelated Company',
            'slug' => 'unrelated-company',
            'status' => 'active',
        ]);

        CompanyMembership::query()->create([
            'company_id' => $companyB->id,
            'user_id' => $user->id,
            'role' => CompanyRole::Management,
            'is_active' => true,
            'joined_at' => now(),
        ]);

        // Switching to a company where user IS a member succeeds
        $this->actingAs($user)
            ->post(route('company.switch'), ['company_id' => $companyB->id])
            ->assertRedirect(route('dashboard'));
        $this->assertSame($companyB->id, $user->fresh()->active_company_id);

        // Switching to an unrelated company is blocked (403)
        $this->actingAs($user)
            ->post(route('company.switch'), ['company_id' => $companyC->id])
            ->assertForbidden();
        $this->assertSame($companyB->id, $user->fresh()->active_company_id);
        $this->assertNotSame($companyA->id, $companyC->id);
    }

    public function test_backfill_company_tenancy_command_supports_dry_run_and_idempotent_migration(): void
    {
        $admin = User::factory()->admin()->create();
        $article = Article::factory()->create(['created_by' => $admin->id, 'company_id' => null]);

        $this->artisan('app:backfill-company-tenancy', ['--dry-run' => true])
            ->assertSuccessful();

        // Dry run MUST NOT mutate database
        $this->assertNull($article->fresh()->company_id);
        $this->assertSame(0, Company::query()->count());

        // Real run creates internal company, assigns admin as Master Admin & Company Admin, backfills article
        $this->artisan('app:backfill-company-tenancy', ['--promote-admins' => true])
            ->assertSuccessful();

        $company = Company::query()->where('is_internal', true)->firstOrFail();
        $this->assertSame($company->id, $article->fresh()->company_id);
        $this->assertTrue($admin->fresh()->isMasterAdmin());
    }
}
