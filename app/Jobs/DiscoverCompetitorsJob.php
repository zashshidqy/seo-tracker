<?php

namespace App\Jobs;

use App\Models\CompetitorDiscoveryRun;
use App\Services\Discovery\AutonomousCompetitorDiscoveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class DiscoverCompetitorsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $discoveryRunId) {}

    public function handle(AutonomousCompetitorDiscoveryService $service): void
    {
        $run = CompetitorDiscoveryRun::query()->find($this->discoveryRunId);
        if ($run === null || in_array($run->status, [CompetitorDiscoveryRun::STATUS_COMPLETED, CompetitorDiscoveryRun::STATUS_FAILED], true)) {
            return;
        }

        $service->executeRun($run, autoCrawlSync: false);
    }

    public function failed(?Throwable $exception): void
    {
        CompetitorDiscoveryRun::query()
            ->where('id', $this->discoveryRunId)
            ->update([
                'status' => CompetitorDiscoveryRun::STATUS_FAILED,
                'error_message' => 'Proses discovery berhenti: '.($exception?->getMessage() ?: 'gangguan tak terduga.'),
                'completed_at' => now(),
            ]);
    }
}
