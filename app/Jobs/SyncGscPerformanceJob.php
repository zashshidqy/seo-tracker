<?php

namespace App\Jobs;

use App\Enums\SyncStatus;
use App\Models\GscSyncRun;
use App\Services\Google\SearchConsole\GscSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncGscPerformanceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 3;

    public int $timeout = 180;

    public bool $failOnTimeout = true;

    /** @var list<int> */
    public array $backoff = [15, 45, 90];

    public function __construct(public readonly int $syncRunId) {}

    public function handle(GscSyncService $syncService): void
    {
        $syncRun = GscSyncRun::query()->with('connection')->find($this->syncRunId);

        if ($syncRun === null) {
            return;
        }

        if (! in_array($syncRun->status, [SyncStatus::Queued, SyncStatus::Running], true)) {
            return;
        }

        $syncService->execute($syncRun);
    }

    public function failed(?Throwable $exception): void
    {
        $syncRun = GscSyncRun::query()->find($this->syncRunId);

        if ($syncRun === null || ! in_array($syncRun->status, [SyncStatus::Queued, SyncStatus::Running], true)) {
            return;
        }

        $syncRun->update([
            'status' => SyncStatus::Failed,
            'error_code' => 'GSC_SYNC_JOB_FAILED',
            'error_message' => 'Proses queue sinkronisasi GSC gagal atau melebihi batas waktu. Periksa Operations Monitor.',
            'completed_at' => now(),
        ]);
    }
}
