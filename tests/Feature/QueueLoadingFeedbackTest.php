<?php

namespace Tests\Feature;

use App\Enums\JobRunStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Queue\JobProgressTracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QueueLoadingFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_progress_tracker_reports_pending_processing_determinate_and_indeterminate_accurately(): void
    {
        $user = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $tracker = app(JobProgressTracker::class);

        // 1. Indeterminate job (total unknown -> progress_pct MUST be null, never fabricated)
        $indeterminate = $tracker->startPending(
            module: 'GSC Performance',
            jobName: 'Sinkronisasi Google Search Console',
            user: $user,
            totalItems: null,
        );

        $this->assertSame(JobRunStatus::Pending, $indeterminate->status);
        $this->assertNull($indeterminate->progressPercentage());

        $tracker->markProcessing($indeterminate);
        $indeterminate->refresh();
        $this->assertSame(JobRunStatus::Processing, $indeterminate->status);
        $this->assertNull($indeterminate->progressPercentage());

        // 2. Determinate job (actual total known -> accurate percentage)
        $determinate = $tracker->startPending(
            module: 'Article Management',
            jobName: 'Sinkronisasi Artikel',
            user: $user,
            totalItems: 100,
        );
        $tracker->updateProgress($determinate, processedItems: 35, totalItems: 100, failedItems: 0);
        $determinate->refresh();

        $this->assertSame(JobRunStatus::Processing, $determinate->status);
        $this->assertSame(35, $determinate->progressPercentage());

        // Status persists across navigation and is returned by JSON polling endpoint
        $this->actingAs($user)
            ->getJson(route('jobs.status'))
            ->assertOk()
            ->assertJsonPath('has_active', true)
            ->assertJsonFragment([
                'job_name' => 'Sinkronisasi Artikel',
                'status' => 'processing',
                'status_label' => 'Sedang diproses',
                'processed_items' => 35,
                'total_items' => 100,
                'progress_pct' => 35,
                'is_indeterminate' => false,
            ])
            ->assertJsonFragment([
                'job_name' => 'Sinkronisasi Google Search Console',
                'progress_pct' => null,
                'is_indeterminate' => true,
            ]);

        // Visible across other authenticated pages while active
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sinkronisasi Artikel')
            ->assertSee('35 / 100');

        $this->actingAs($user)
            ->get(route('articles.index'))
            ->assertOk()
            ->assertSee('Sinkronisasi Artikel')
            ->assertSee('Sedang diproses');
    }

    public function test_completed_and_failed_jobs_stop_active_polling_and_redact_sensitive_errors(): void
    {
        $user = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $otherUser = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $tracker = app(JobProgressTracker::class);

        $okRun = $tracker->startPending('SEO Checker', 'Audit SEO Artikel', $user, totalItems: 1);
        $tracker->markCompleted($okRun, processedItems: 1);

        $failedRun = $tracker->startPending('WordPress Sync', 'Sinkronisasi Post WordPress', $user);
        $tracker->markFailed($failedRun, 'HTTP 401 gagal untuk Bearer secret-token-xyz dan ya29.SENSITIVE');

        $response = $this->actingAs($user)->getJson(route('jobs.status'));
        $response->assertOk()
            ->assertJsonPath('has_active', false)
            ->assertJsonFragment([
                'job_name' => 'Audit SEO Artikel',
                'status' => 'completed',
                'status_label' => 'Berhasil',
                'is_terminal' => true,
            ])
            ->assertJsonFragment([
                'job_name' => 'Sinkronisasi Post WordPress',
                'status' => 'failed',
                'status_label' => 'Gagal',
                'is_terminal' => true,
            ]);

        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('secret-token-xyz', $content);
        $this->assertStringNotContainsString('ya29.SENSITIVE', $content);
        $this->assertStringContainsString('[REDACTED]', $content);

        // Non-admin user isolation: other user does not see another user's private job runs
        $this->actingAs($otherUser)
            ->getJson(route('jobs.status'))
            ->assertOk()
            ->assertJsonPath('jobs', []);
    }
}
