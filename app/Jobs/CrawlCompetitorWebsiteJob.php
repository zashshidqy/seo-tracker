<?php

namespace App\Jobs;

use App\Models\Website;
use App\Services\Competitors\UnifiedCompetitorAnalysisService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class CrawlCompetitorWebsiteJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public readonly int $websiteId,
        public readonly int $maxPages = 8,
    ) {}

    public function handle(UnifiedCompetitorAnalysisService $service): void
    {
        $website = Website::query()->competitors()->find($this->websiteId);
        if ($website === null || $website->is_excluded) {
            return;
        }

        $website->update(['discovery_status' => 'crawling']);
        $service->crawlAndAnalyzeWebsite($website, null, $this->maxPages, true);
        $website->update(['discovery_status' => 'completed']);
    }

    public function failed(?Throwable $exception): void
    {
        Website::query()
            ->where('id', $this->websiteId)
            ->update(['discovery_status' => 'failed']);
    }
}
