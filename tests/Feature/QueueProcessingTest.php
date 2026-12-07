<?php

namespace Tests\Feature;

use App\Enums\AuditStatus;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Jobs\ImportSitemapJob;
use App\Jobs\RunSeoAuditJob;
use App\Jobs\SyncGscPerformanceJob;
use App\Models\Article;
use App\Models\Audit;
use App\Models\GscConnection;
use App\Models\GscSyncRun;
use App\Models\User;
use App\Services\Google\SearchConsole\GscSyncService;
use App\Services\Seo\SeoAuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class QueueProcessingTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_config_and_job_timeout_retry_invariants_prevent_double_execution(): void
    {
        $retryAfter = (int) config('queue.connections.database.retry_after');
        $afterCommit = (bool) config('queue.connections.database.after_commit');

        $auditJob = new RunSeoAuditJob(1);
        $syncJob = new SyncGscPerformanceJob(1);
        $sitemapJob = new ImportSitemapJob('https://demo.example.test/sitemap.xml', 1);

        $maxJobTimeout = max($auditJob->timeout, $syncJob->timeout, $sitemapJob->timeout);

        $this->assertGreaterThan($maxJobTimeout, $retryAfter);
        $this->assertTrue($afterCommit);
        $this->assertTrue($auditJob->failOnTimeout);
        $this->assertTrue($syncJob->failOnTimeout);
        $this->assertTrue($sitemapJob->failOnTimeout);
        $this->assertSame(3, $auditJob->tries);
        $this->assertSame(3, $syncJob->tries);
        $this->assertSame(3, $sitemapJob->tries);
    }

    public function test_database_queue_worker_processes_sync_job_from_queued_to_completed(): void
    {
        config(['queue.default' => 'database']);

        $admin = User::factory()->admin()->create();
        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response([
                'rows' => [
                    [
                        'keys' => ['https://demo.example.test/queued-page'],
                        'clicks' => 14,
                        'impressions' => 280,
                        'ctr' => 0.05,
                        'position' => 4.2,
                    ],
                ],
            ], 200),
        ]);

        $syncRun = app(GscSyncService::class)->requestSync(
            connection: $connection,
            reportType: GscReportType::Web,
            preset: GscDimensionPreset::PagePerformance,
            startDate: '2026-03-01',
            endDate: '2026-03-28',
            actor: $admin,
            runSync: false,
        );

        $this->assertSame(SyncStatus::Queued, $syncRun->status);
        $this->assertSame(1, DB::table('jobs')->where('queue', 'default')->count());

        // Frontend status endpoint reports non-terminal queued state before worker runs
        $this->actingAs($admin)
            ->getJson(route('google.sync-runs.status', $syncRun))
            ->assertOk()
            ->assertJson([
                'id' => $syncRun->id,
                'status' => 'queued',
                'is_terminal' => false,
            ]);

        // Run real database queue worker once
        Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'default',
            '--once' => true,
            '--tries' => 3,
        ]);

        $this->assertSame(0, DB::table('jobs')->count());
        $syncRun->refresh();
        $this->assertSame(SyncStatus::Completed, $syncRun->status);
        $this->assertSame(1, $syncRun->rows_received);
        $this->assertNotNull($syncRun->completed_at);

        // Frontend status endpoint reports terminal completed state after worker finishes
        $this->actingAs($admin)
            ->getJson(route('google.sync-runs.status', $syncRun))
            ->assertOk()
            ->assertJson([
                'id' => $syncRun->id,
                'status' => 'completed',
                'rows_received' => 1,
                'is_terminal' => true,
            ]);
    }

    public function test_duplicate_dispatch_is_deduplicated_for_pending_audits_and_gsc_syncs(): void
    {
        Queue::fake();

        $staff = User::factory()->seoStaff()->create();
        $article = Article::factory()->create();

        $audit1 = app(SeoAuditService::class)->requestAudit($article, $staff, runSync: false);
        $audit2 = app(SeoAuditService::class)->requestAudit($article, $staff, runSync: false);

        $this->assertSame($audit1->id, $audit2->id);
        $this->assertSame(1, Audit::query()->where('article_id', $article->id)->count());
        Queue::assertPushed(RunSeoAuditJob::class, 1);

        $connection = GscConnection::factory()->create(['property_url' => 'sc-domain:demo.example.test']);
        $sync1 = app(GscSyncService::class)->requestSync(
            $connection,
            GscReportType::Web,
            GscDimensionPreset::PagePerformance,
            '2026-03-01',
            '2026-03-28',
            actor: $staff,
            runSync: false,
        );
        $sync2 = app(GscSyncService::class)->requestSync(
            $connection,
            GscReportType::Web,
            GscDimensionPreset::PagePerformance,
            '2026-03-01',
            '2026-03-28',
            actor: $staff,
            runSync: false,
        );

        $this->assertSame($sync1->id, $sync2->id);
        $this->assertSame(1, GscSyncRun::query()->count());
        Queue::assertPushed(SyncGscPerformanceJob::class, 1);
    }

    public function test_job_failure_hooks_and_inactive_article_never_leave_records_stuck_in_queued(): void
    {
        $admin = User::factory()->admin()->create();
        $inactiveArticle = Article::factory()->create(['is_active' => false]);
        $inactiveAudit = Audit::factory()->create([
            'article_id' => $inactiveArticle->id,
            'status' => AuditStatus::Queued,
            'completed_at' => null,
        ]);

        // Inactive article transitions to failed rather than staying queued forever
        (new RunSeoAuditJob($inactiveAudit->id))->handle(app(SeoAuditService::class));
        $inactiveAudit->refresh();
        $this->assertSame(AuditStatus::Failed, $inactiveAudit->status);
        $this->assertSame('ARTICLE_INACTIVE', $inactiveAudit->error_code);
        $this->assertNotNull($inactiveAudit->completed_at);

        // Audit job failed() hook marks stuck audit failed cleanly
        $stuckAudit = Audit::factory()->create([
            'status' => AuditStatus::Running,
            'completed_at' => null,
        ]);
        (new RunSeoAuditJob($stuckAudit->id))->failed(new RuntimeException('Worker timeout'));
        $stuckAudit->refresh();
        $this->assertSame(AuditStatus::Failed, $stuckAudit->status);
        $this->assertSame('AUDIT_JOB_FAILED', $stuckAudit->error_code);
        $this->assertNotNull($stuckAudit->completed_at);

        // Audit status endpoint & queued view render loading poller when queued
        $queuedAudit = Audit::factory()->create(['status' => AuditStatus::Queued, 'completed_at' => null]);
        $this->actingAs($admin)
            ->get(route('audits.show', $queuedAudit))
            ->assertOk()
            ->assertSee('data-job-poll-url=', false);

        $this->actingAs($admin)
            ->getJson(route('audits.status', $queuedAudit))
            ->assertOk()
            ->assertJson(['id' => $queuedAudit->id, 'status' => 'queued', 'is_terminal' => false]);

        // GSC sync job failed() hook marks stuck sync run failed cleanly
        $connection = GscConnection::factory()->create();
        $stuckSync = GscSyncRun::query()->create([
            'connection_id' => $connection->id,
            'property_url' => (string) $connection->property_url,
            'report_type' => GscReportType::Web,
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-28',
            'dimension_schema' => ['page'],
            'status' => SyncStatus::Running,
            'rows_received' => 0,
        ]);

        (new SyncGscPerformanceJob($stuckSync->id))->failed(new RuntimeException('Max attempts exceeded'));
        $stuckSync->refresh();
        $this->assertSame(SyncStatus::Failed, $stuckSync->status);
        $this->assertSame('GSC_SYNC_JOB_FAILED', $stuckSync->error_code);
        $this->assertNotNull($stuckSync->completed_at);
    }
}
