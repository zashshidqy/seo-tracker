<?php

namespace Tests\Feature;

use App\Enums\AuditStatus;
use App\Enums\UserRole;
use App\Jobs\RunSeoAuditJob;
use App\Models\Article;
use App\Models\Audit;
use App\Models\Company;
use App\Models\User;
use App\Models\Website;
use App\Services\Seo\AuditOperationalConfigService;
use App\Services\Seo\OnDemandArticleAuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OnDemandArticleAuditTest extends TestCase
{
    use RefreshDatabase;

    private function setupTenantWithArticle(): array
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $company = Company::query()->create([
            'name' => 'PT Audit Otomatis',
            'slug' => 'pt-audit-otomatis',
            'status' => 'active',
            'owner_user_id' => $admin->id,
        ]);
        $admin->forceFill(['active_company_id' => $company->id])->save();
        $company->users()->syncWithoutDetaching([$admin->id => ['role' => 'company_admin', 'is_active' => true]]);

        $website = Website::query()->create([
            'company_id' => $company->id,
            'ownership_type' => 'own',
            'name' => 'Audit Web',
            'domain' => 'auditweb.example',
            'base_url' => 'https://auditweb.example',
            'platform' => 'wordpress',
            'status' => 'active',
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);

        $article = Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'title' => 'Panduan Keamanan Jaringan',
            'url' => 'https://auditweb.example/panduan-keamanan',
            'normalized_url' => 'https://auditweb.example/panduan-keamanan',
            'is_active' => true,
        ]);

        return [$admin, $company, $website, $article];
    }

    public function test_1_and_2_first_open_queues_single_audit_and_fresh_audit_reuses_result_without_new_job(): void
    {
        Queue::fake();
        [$admin, $company, $website, $article] = $this->setupTenantWithArticle();

        // Test 1: First open queues 1 background audit automatically
        $this->actingAs($admin)
            ->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('Audit SEO dalam Antrean')
            ->assertSee('Antrean');

        $this->assertSame(1, Audit::query()->where('article_id', $article->id)->count());
        $audit = Audit::query()->where('article_id', $article->id)->firstOrFail();
        $this->assertSame(OnDemandArticleAuditService::TRIGGER_AUTOMATIC_ON_OPEN, $audit->trigger_source);
        Queue::assertPushed(RunSeoAuditJob::class, 1);

        // Mark audit completed (fresh < 24h)
        $audit->update([
            'status' => AuditStatus::Completed,
            'seo_score' => 88.5,
            'coverage_pct' => 100.0,
            'completed_at' => now(),
        ]);

        // Test 2: Second user opens fresh article -> ZERO new jobs, displays stored result immediately
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true, 'active_company_id' => $company->id]);
        $company->users()->syncWithoutDetaching([$staff->id => ['role' => 'seo_staff', 'is_active' => true]]);

        $this->actingAs($staff)
            ->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('Audit Terbaru')
            ->assertDontSee('Audit SEO dalam Antrean');

        $this->assertSame(1, Audit::query()->where('article_id', $article->id)->count());
        Queue::assertPushed(RunSeoAuditJob::class, 1);
    }

    public function test_3_and_9_five_users_opening_same_article_and_returning_create_only_one_shared_job(): void
    {
        Queue::fake();
        [$admin, $company, , $article] = $this->setupTenantWithArticle();

        $users = [$admin];
        foreach ([UserRole::SeoStaff, UserRole::SeoStaff, UserRole::SeoStaff, UserRole::Management] as $role) {
            $u = User::factory()->create(['role' => $role, 'is_active' => true, 'active_company_id' => $company->id]);
            $company->users()->syncWithoutDetaching([$u->id => ['role' => 'seo_staff', 'is_active' => true]]);
            $users[] = $u;
        }

        // Simulate 5 users opening the SAME article
        foreach ($users as $u) {
            $this->actingAs($u)
                ->get(route('articles.show', $article))
                ->assertOk()
                ->assertSee('Audit SEO dalam Antrean');
        }

        // Navigate away & return (Test 9)
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('articles.show', $article))->assertOk();

        // Strictly ONE shared audit record & ONE unique job across all 5 users + return visit!
        $this->assertSame(1, Audit::query()->where('article_id', $article->id)->count());
        Queue::assertPushed(RunSeoAuditJob::class, 1);
    }

    public function test_4_five_different_articles_respect_concurrency_limits(): void
    {
        Queue::fake();
        [$admin, $company, $website] = $this->setupTenantWithArticle();

        // Cap global concurrency at 3 to prove server overload protection
        app(AuditOperationalConfigService::class)->update([
            'auto_audit_enabled' => true,
            'freshness_ttl_hours' => 24,
            'max_concurrent_global' => 3,
            'max_queued_per_workspace' => 10,
            'retry_limit' => 3,
            'timeout_seconds' => 90,
            'queue_name' => 'default',
        ], $admin);

        $articles = [];
        for ($i = 1; $i <= 5; $i++) {
            $articles[] = Article::factory()->create([
                'company_id' => $company->id,
                'website_id' => $website->id,
                'url' => "https://auditweb.example/artikel-{$i}",
                'normalized_url' => "https://auditweb.example/artikel-{$i}",
                'is_active' => true,
            ]);
        }

        foreach ($articles as $art) {
            $this->actingAs($admin)->get(route('articles.show', $art))->assertOk();
        }

        // Exactly 3 queued (capped by max_concurrent_global=3), 2 gracefully deferred without error
        $this->assertSame(3, Audit::query()->where('status', AuditStatus::Queued->value)->count());
        Queue::assertPushed(RunSeoAuditJob::class, 3);
    }

    public function test_5_expired_audit_preserves_previous_result_and_queues_background_refresh(): void
    {
        Queue::fake();
        [$admin, $company, $website, $article] = $this->setupTenantWithArticle();

        $oldAudit = Audit::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'article_id' => $article->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 74.0,
            'coverage_pct' => 100.0,
            'scoring_version' => (string) config('seo.scoring.version', '1.0'),
            'crawler_version' => (string) config('seo.crawler.version', '2.0'),
            'completed_at' => now()->subHours(30),
        ]);

        $this->actingAs($admin)
            ->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('Outdated')
            ->assertSee('Snapshot #'.$oldAudit->id);

        $this->assertSame(2, Audit::query()->where('article_id', $article->id)->count());
        Queue::assertPushed(RunSeoAuditJob::class, 1);
    }

    public function test_6_article_fingerprint_change_marks_outdated_and_triggers_article_updated_audit(): void
    {
        Queue::fake();
        [$admin, $company, $website, $article] = $this->setupTenantWithArticle();

        Audit::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'article_id' => $article->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 80.0,
            'coverage_pct' => 100.0,
            'scoring_version' => (string) config('seo.scoring.version', '1.0'),
            'crawler_version' => (string) config('seo.crawler.version', '2.0'),
            'content_fingerprint' => hash('sha256', 'old-content-v1'),
            'completed_at' => now()->subMinutes(10),
        ]);

        // Article content changed -> fingerprint differs!
        $article->update(['content_fingerprint' => hash('sha256', 'new-content-v2')]);

        $this->actingAs($admin)
            ->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('Outdated');

        $newest = Audit::query()->where('article_id', $article->id)->latest('id')->firstOrFail();
        $this->assertSame(OnDemandArticleAuditService::TRIGGER_ARTICLE_UPDATED, $newest->trigger_source);
        Queue::assertPushed(RunSeoAuditJob::class, 1);
    }

    public function test_7_failed_audit_preserves_previous_result_shows_retry_and_avoids_retry_storm(): void
    {
        Queue::fake();
        [$admin, $company, $website, $article] = $this->setupTenantWithArticle();

        $goodAudit = Audit::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'article_id' => $article->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 82.0,
            'coverage_pct' => 100.0,
            'completed_at' => now()->subDays(2),
        ]);

        Audit::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'article_id' => $article->id,
            'status' => AuditStatus::Failed,
            'error_code' => 'CRAWL_TIMEOUT',
            'error_message' => 'Timeout saat mengambil HTML.',
            'completed_at' => now()->subMinutes(3),
        ]);

        $this->actingAs($admin)
            ->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('Pemeriksaan SEO Belum Berhasil')
            ->assertSee('Coba lagi')
            ->assertSee('Snapshot #'.$goodAudit->id);

        // No infinite retry loop within cooldown window!
        Queue::assertNothingPushed();
    }

    public function test_8_tenant_isolation_and_master_admin_operational_settings(): void
    {
        [$admin, , , $article] = $this->setupTenantWithArticle();

        // Another company's user cannot view this article's audit
        $otherUser = User::factory()->management()->create(['is_active' => true]);
        $otherCompany = Company::query()->create(['name' => 'PT Luar', 'slug' => 'pt-luar', 'status' => 'active', 'owner_user_id' => $otherUser->id]);
        $otherUser->forceFill(['active_company_id' => $otherCompany->id])->save();
        $otherCompany->users()->syncWithoutDetaching([$otherUser->id => ['role' => 'company_admin', 'is_active' => true]]);

        $this->actingAs($otherUser)->get(route('articles.show', $article))->assertForbidden();

        // Non-Master Admin cannot change operational audit settings
        $this->actingAs($admin)->put(route('master-admin.platform.audit-settings.update'), [
            'freshness_ttl_hours' => 12,
            'max_concurrent_global' => 4,
            'max_queued_per_workspace' => 8,
            'retry_limit' => 2,
            'timeout_seconds' => 60,
            'queue_name' => 'default',
        ])->assertForbidden();

        // Master Admin CAN update operational audit settings
        $master = User::factory()->create(['is_master_admin' => true, 'is_active' => true]);
        $this->actingAs($master)
            ->put(route('master-admin.platform.audit-settings.update'), [
                'auto_audit_enabled' => '1',
                'freshness_ttl_hours' => 12,
                'max_concurrent_global' => 8,
                'max_queued_per_workspace' => 15,
                'retry_limit' => 2,
                'timeout_seconds' => 120,
                'queue_name' => 'audits',
            ])
            ->assertRedirect(route('master-admin.platform.index'));

        $cfg = app(AuditOperationalConfigService::class);
        $this->assertSame(12, $cfg->freshnessTtlHours());
        $this->assertSame(8, $cfg->maxConcurrentGlobal());
        $this->assertSame('audits', $cfg->queueName());
    }
}
