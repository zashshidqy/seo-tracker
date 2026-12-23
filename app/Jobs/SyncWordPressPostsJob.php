<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\WordPress\WordPressPostSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncWordPressPostsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(
        public readonly string $siteUrl,
        public readonly ?int $actorId = null,
    ) {}

    public function handle(WordPressPostSyncService $syncService): void
    {
        $actor = $this->actorId !== null ? User::query()->find($this->actorId) : null;

        $syncService->syncPublishedPosts($this->siteUrl, $actor);
    }
}
