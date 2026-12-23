<?php

namespace App\Jobs;

use App\Enums\SerpDevice;
use App\Models\ManagedKeyword;
use App\Models\User;
use App\Services\Ranking\RankingMonitorService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckKeywordRankingJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(
        public readonly int $managedKeywordId,
        public readonly string $deviceValue,
        public readonly int $actorUserId,
    ) {}

    public function handle(RankingMonitorService $rankingService): void
    {
        $keyword = ManagedKeyword::query()->find($this->managedKeywordId);
        $actor = User::query()->find($this->actorUserId);
        $device = SerpDevice::tryFrom($this->deviceValue);

        if ($keyword === null || $actor === null || $device === null) {
            return;
        }

        $rankingService->runCheck($keyword, $device, $actor);
    }
}
