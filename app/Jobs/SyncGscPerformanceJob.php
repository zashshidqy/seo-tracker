<?php

namespace App\Jobs;

use App\Models\GscSyncRun;
use App\Services\Google\SearchConsole\GscSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncGscPerformanceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    /** @var list<int> */
    public array $backoff = [15, 45, 90];

    public function __construct(public readonly int $syncRunId) {}

    public function handle(GscSyncService $syncService): void
    {
        $syncRun = GscSyncRun::query()->with('connection')->find($this->syncRunId);

        if ($syncRun === null) {
            return;
        }

        $syncService->execute($syncRun);
    }
}
