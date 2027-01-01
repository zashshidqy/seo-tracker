<?php

namespace Tests\Feature;

use App\Enums\AuditStatus;
use App\Enums\JobRunStatus;
use App\Jobs\RunSeoAuditJob;
use App\Models\Article;
use App\Models\Audit;
use App\Models\BackgroundJobRun;
use App\Models\Company;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AuditProgressCardTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspaceArticle(): array
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $company = Company::query()->create([
            'name' => 'PT Progres Audit',
            'slug' => 'pt-progres-audit',
            'status' => 'active',
            'owner_user_id' => $admin->id,
        ]);
        $admin->forceFill(['active_company_id' => $company->id])->save();
        $company->users()->syncWithoutDetaching([$admin->id => ['role' => 'company_admin', 'is_active' => true]]);

        $website = Website::query()->create([
            'company_id' => $company->id,
            'ownership_type' => 'own',
            'name' => 'Progres Web',
            'domain' => 'progresweb.example',
            'base_url' => 'https://progresweb.example',
            'platform' => 'wordpress',
            'status' => 'active',
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);

        $article = Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'title' => 'Panduan Lengkap Optimasi Technical SEO dan Structured Data untuk Situs Berita Nasional Modern',
            'url' => 'https://progresweb.example/panduan-technical-seo',
            'normalized_url' => 'https://progresweb.example/panduan-technical-seo',
            'is_active' => true,
        ]);

        return [$admin, $company, $website, $article];
    }

    public function test_status_endpoint_returns_single_source_payload_for_all_four_states(): void
    {
        [$admin, $company, $website, $article] = $this->createWorkspaceArticle();

        // 1. Queued (fresh)
        $queued = Audit::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'article_id' => $article->id,
            'status' => AuditStatus::Queued,
            'seo_score' => null,
            'coverage_pct' => 0,
            'created_at' => now()->subSeconds(5),
        ]);

        $this->actingAs($admin)
            ->getJson(route('audits.status', $queued))
            ->assertOk()
            ->assertJson([
                'id' => $queued->id,
                'article_id' => $article->id,
                'status' => 'queued',
                'stage' => 'queued',
                'label' => 'Antrean',
                'is_terminal' => false,
                'coverage_formatted' => '—',
                'queue_warning' => false,
            ]);

        // 1b. Queued too long (>= 25s) -> triggers honest queue worker warning
        $queued->forceFill(['created_at' => now()->subSeconds(35)])->save();
        $this->actingAs($admin)
            ->getJson(route('audits.status', $queued))
            ->assertOk()
            ->assertJson([
                'stage' => 'queued',
                'queue_warning' => true,
            ])
            ->assertJsonPath('queue_warning_message', fn (string $msg): bool => str_contains($msg, 'queue:work'));

        // 2. Running
        $queued->forceFill([
            'status' => AuditStatus::Running,
            'started_at' => now()->subSeconds(8),
        ])->save();

        $this->actingAs($admin)
            ->getJson(route('audits.status', $queued))
            ->assertOk()
            ->assertJson([
                'status' => 'running',
                'stage' => 'running',
                'label' => 'Memeriksa',
                'is_terminal' => false,
                'coverage_formatted' => '—',
                'queue_warning' => false,
            ]);

        // 3. Completed
        $queued->forceFill([
            'status' => AuditStatus::Completed,
            'seo_score' => 91.5,
            'coverage_pct' => 100.0,
            'completed_at' => now(),
        ])->save();

        $this->actingAs($admin)
            ->getJson(route('audits.status', $queued))
            ->assertOk()
            ->assertJson([
                'status' => 'completed',
                'stage' => 'completed',
                'label' => 'Selesai',
                'is_terminal' => true,
                'seo_score_formatted' => '91.5',
                'coverage_formatted' => '100.0%',
            ]);

        // 4. Failed (and secret redaction!)
        $failed = Audit::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'article_id' => $article->id,
            'status' => AuditStatus::Failed,
            'error_code' => 'HTTP_ERROR',
            'error_message' => 'Gagal fetch dengan Authorization: Bearer ya29.secret_token_xyz123',
            'completed_at' => now(),
        ]);

        $failedResp = $this->actingAs($admin)
            ->getJson(route('audits.status', $failed))
            ->assertOk()
            ->assertJson([
                'status' => 'failed',
                'stage' => 'failed',
                'label' => 'Gagal',
                'is_terminal' => true,
                'coverage_formatted' => '—',
            ]);

        $this->assertStringNotContainsString('ya29.secret_token_xyz123', (string) $failedResp->json('error_message'));
    }

    public function test_article_show_renders_unified_card_suppresses_duplicate_queue_bar_and_disables_button(): void
    {
        Queue::fake();
        [$admin, $company, $website, $article] = $this->createWorkspaceArticle();

        $queuedAudit = Audit::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'article_id' => $article->id,
            'status' => AuditStatus::Queued,
            'coverage_pct' => 0,
            'created_at' => now()->subSeconds(6),
        ]);

        // Create a linked BackgroundJobRun for this article AND another unrelated job
        BackgroundJobRun::query()->create([
            'uuid' => (string) str()->uuid(),
            'user_id' => $admin->id,
            'module' => 'seo_audit',
            'job_name' => 'Audit SEO #'.$queuedAudit->id,
            'status' => JobRunStatus::Pending,
            'total_items' => 1,
            'processed_items' => 0,
            'subject_type' => Audit::class,
            'subject_id' => $queuedAudit->id,
            'meta' => ['article_id' => $article->id],
        ]);

        $otherJob = BackgroundJobRun::query()->create([
            'uuid' => (string) str()->uuid(),
            'user_id' => $admin->id,
            'module' => 'gsc_sync',
            'job_name' => 'Sinkronisasi GSC Harian',
            'status' => JobRunStatus::Processing,
            'total_items' => 100,
            'processed_items' => 45,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('articles.show', $article))
            ->assertOk();

        $html = $response->getContent();

        // Unified card renders with single-source stage indicators & disabled trigger button
        $response
            ->assertSee('data-audit-progress-card', false)
            ->assertSee('is-stage-queued', false)
            ->assertSee('Antrean')
            ->assertSee('Memeriksa')
            ->assertSee('Selesai')
            ->assertSee('data-suppress-article-id="'.$article->id.'"', false)
            ->assertSee('disabled aria-disabled="true"', false)
            ->assertSee('Audit Berjalan...');

        // History table shows "—" instead of misleading 0.0% before completion
        $response->assertSee('data-audit-row-coverage>—', false);

        // Duplicate audit job is suppressed inside #nbQueueStatusRegion, while unrelated GSC job still renders
        $this->assertStringContainsString('Sinkronisasi GSC Harian', $html);
        $this->assertStringNotContainsString('Audit SEO #'.$queuedAudit->id, $html);
        $this->assertNotNull($otherJob->id);
    }

    public function test_failed_card_renders_retry_button_and_return_to_article_redirects_back(): void
    {
        Queue::fake();
        [$admin, $company, $website, $article] = $this->createWorkspaceArticle();

        Audit::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'article_id' => $article->id,
            'status' => AuditStatus::Failed,
            'error_code' => 'CRAWL_TIMEOUT',
            'error_message' => 'Server target tidak merespons dalam 30 detik.',
            'completed_at' => now()->subMinutes(2),
        ]);

        $this->actingAs($admin)
            ->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('is-stage-failed', false)
            ->assertSee('Pemeriksaan SEO Belum Berhasil')
            ->assertSee('Server target tidak merespons dalam 30 detik.')
            ->assertSee('Coba lagi');

        // Submitting retry with return_to=article redirects straight back to /articles/{id}
        $this->actingAs($admin)
            ->post(route('articles.audits.store', $article), [
                'run_mode' => 'queue',
                'return_to' => 'article',
            ])
            ->assertRedirect(route('articles.show', $article));

        Queue::assertPushed(RunSeoAuditJob::class, 1);
    }
}
