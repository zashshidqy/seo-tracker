<?php

namespace App\Jobs;

use App\Models\BackgroundJobRun;
use App\Models\User;
use App\Services\Queue\JobProgressTracker;
use App\Services\WordPress\WordPressPostSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncWordPressPostsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(
        public readonly string $siteUrl,
        public readonly ?int $actorId = null,
        public readonly ?int $jobRunId = null,
    ) {}

    public function handle(WordPressPostSyncService $syncService, JobProgressTracker $tracker): void
    {
        $run = $this->jobRunId !== null ? BackgroundJobRun::query()->find($this->jobRunId) : null;
        if ($run !== null) {
            $tracker->markProcessing($run);
        }

        $actor = $this->actorId !== null ? User::query()->find($this->actorId) : null;
        $summary = $syncService->syncPublishedPosts($this->siteUrl, $actor);

        if ($run !== null) {
            $processed = (int) ($summary['imported'] ?? 0) + (int) ($summary['updated'] ?? 0) + (int) ($summary['unchanged'] ?? 0);
            $tracker->markCompleted($run, processedItems: $processed, failedItems: (int) ($summary['failed'] ?? 0));
        }
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->jobRunId === null) {
            return;
        }

        $run = BackgroundJobRun::query()->find($this->jobRunId);
        if ($run !== null) {
            app(JobProgressTracker::class)->markFailed(
                $run,
                $exception?->getMessage() ?: 'Sinkronisasi artikel WordPress gagal diproses.',
            );
        }
    }
}
