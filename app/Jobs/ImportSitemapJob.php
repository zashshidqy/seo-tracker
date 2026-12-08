<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\ActivityLogger;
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
    ) {}

    public function handle(SitemapImporter $importer): void
    {
        $actor = User::query()->find($this->userId);

        if ($actor === null || ! $actor->isActive()) {
            return;
        }

        $importer->import($this->sitemapUrl, $actor);
    }

    public function failed(?Throwable $exception): void
    {
        $actor = User::query()->find($this->userId);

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
