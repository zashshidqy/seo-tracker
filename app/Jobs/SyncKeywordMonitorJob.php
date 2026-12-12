<?php

namespace App\Jobs;

use App\Enums\SyncStatus;
use App\Models\KeywordSyncHistory;
use App\Services\KeywordMonitor\KeywordMonitorSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncKeywordMonitorJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 3;

    public int $timeout = 180;

    public bool $failOnTimeout = true;

    /** @var list<int> */
    public array $backoff = [15, 45, 90];

    public function __construct(public readonly int $syncHistoryId) {}

    public function handle(KeywordMonitorSyncService $syncService): void
    {
        $history = KeywordSyncHistory::query()->with('connection')->find($this->syncHistoryId);

        if ($history === null) {
            return;
        }

        if (! in_array($history->status, [SyncStatus::Queued, SyncStatus::Running], true)) {
            return;
        }

        $syncService->execute($history);
    }

    public function failed(?Throwable $exception): void
    {
        $history = KeywordSyncHistory::query()->find($this->syncHistoryId);

        if ($history === null || ! in_array($history->status, [SyncStatus::Queued, SyncStatus::Running], true)) {
            return;
        }

        $history->update([
            'status' => SyncStatus::Failed,
            'error_code' => 'KEYWORD_SYNC_JOB_FAILED',
            'error_message' => 'Proses queue sinkronisasi Keyword Monitor gagal atau melebihi batas waktu. Periksa Operations Monitor.',
            'finished_at' => now(),
        ]);
    }
}
