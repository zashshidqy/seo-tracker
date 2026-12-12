<?php

namespace App\Jobs;

use App\Models\SerpSyncHistory;
use App\Services\Serp\SerpRankSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunSerpRankCheckJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 3;

    public int $timeout = 300;

    public bool $failOnTimeout = true;

    /** @var list<int> */
    public array $backoff = [30, 90, 180];

    public function __construct(public readonly int $syncHistoryId) {}

    public function handle(SerpRankSyncService $syncService): void
    {
        $history = SerpSyncHistory::query()->find($this->syncHistoryId);

        if ($history === null) {
            return;
        }

        if (! in_array($history->status, [SerpSyncHistory::STATUS_QUEUED, SerpSyncHistory::STATUS_RUNNING], true)) {
            return;
        }

        $syncService->execute($history);
    }

    public function failed(?Throwable $exception): void
    {
        $history = SerpSyncHistory::query()->find($this->syncHistoryId);

        if ($history === null || $history->isTerminal()) {
            return;
        }

        $history->update([
            'status' => SerpSyncHistory::STATUS_FAILED,
            'error_code' => 'SERP_SYNC_JOB_FAILED',
            'error_message' => 'Proses queue pemeriksaan SERP gagal atau melebihi batas waktu. Periksa Operations Monitor.',
            'finished_at' => now(),
        ]);
    }
}
