<?php

namespace App\Jobs;

use App\Models\BackgroundJobRun;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Queue\JobProgressTracker;
use App\Services\Sitemap\SitemapImporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ImportSitemapJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 3;

    public int $timeout = 120;

    public bool $failOnTimeout = true;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly string $sitemapUrl,
        public readonly int $userId,
        public readonly ?int $jobRunId = null,
    ) {}

    public function handle(SitemapImporter $importer, JobProgressTracker $tracker): void
    {
        $run = $this->jobRunId !== null ? BackgroundJobRun::query()->find($this->jobRunId) : null;
        if ($run !== null) {
            $tracker->markProcessing($run);
        }

        $actor = User::query()->find($this->userId);

        if ($actor === null || ! $actor->isActive()) {
            if ($run !== null) {
                $tracker->markCancelled($run, 'Akun pemicu import tidak aktif.');
            }

            return;
        }

        $summary = $importer->import($this->sitemapUrl, $actor);

        if ($run !== null) {
            $processed = (int) ($summary['imported'] ?? 0) + (int) ($summary['skipped_duplicate'] ?? 0);
            $failed = (int) ($summary['invalid'] ?? 0) + (int) ($summary['failed'] ?? 0);
            $tracker->markCompleted($run, processedItems: $processed, failedItems: $failed);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $actor = User::query()->find($this->userId);

        if ($this->jobRunId !== null) {
            $run = BackgroundJobRun::query()->find($this->jobRunId);
            if ($run !== null) {
                app(JobProgressTracker::class)->markFailed(
                    $run,
                    $exception?->getMessage() ?: 'Import sitemap gagal diproses.',
                );
            }
        }

        app(ActivityLogger::class)->log(
            action: 'sitemap.import_job_failed',
            actor: $actor,
            metadata: [
                'sitemap_url' => $this->sitemapUrl,
                'error' => $exception ? class_basename($exception) : 'UnknownError',
            ],
        );
    }
}
