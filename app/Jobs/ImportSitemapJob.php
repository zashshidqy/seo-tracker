<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Sitemap\SitemapImporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ImportSitemapJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly string $sitemapUrl,
        public readonly int $userId,
    ) {}

    public function handle(SitemapImporter $importer): void
    {
        $actor = User::query()->find($this->userId);

        if ($actor === null || ! $actor->isActive()) {
            return;
        }

        $importer->import($this->sitemapUrl, $actor);
    }
}
