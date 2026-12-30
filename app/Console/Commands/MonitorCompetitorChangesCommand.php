<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Services\Competitors\UnifiedCompetitorAnalysisService;
use Illuminate\Console\Command;

/**
 * Weekly Free Competitor Website Change Monitoring.
 *
 * Strictly uses public HTML crawling & factual diffing — zero paid SERP APIs,
 * zero automated Google scraping, zero private competitor data access.
 */
class MonitorCompetitorChangesCommand extends Command
{
    protected $signature = 'app:monitor-competitor-changes
        {--website= : Batasi ke website_id kompetitor tertentu}
        {--max-pages=10 : Maksimum halaman per website per eksekusi}';

    protected $description = 'Crawl ulang halaman publik kompetitor secara mingguan untuk mendeteksi perubahan HTML/SEO aktual.';

    public function handle(UnifiedCompetitorAnalysisService $service): int
    {
        $maxPages = max(1, min(30, (int) $this->option('max-pages')));
        $websiteId = $this->option('website') ? (int) $this->option('website') : null;

        $competitors = Website::query()
            ->competitors()
            ->where('status', 'active')
            ->where('weekly_monitoring_enabled', true)
            ->when($websiteId !== null, fn ($q) => $q->where('id', $websiteId))
            ->orderBy('last_crawled_at')
            ->get();

        if ($competitors->isEmpty()) {
            $this->info('Weekly competitor monitoring: tidak ada website kompetitor aktif dengan monitoring mingguan.');

            return self::SUCCESS;
        }

        $totalAudited = 0;
        $totalChanges = 0;

        foreach ($competitors as $competitor) {
            $summary = $service->crawlAndAnalyzeWebsite($competitor, null, $maxPages, true);
            $totalAudited += $summary['audited_pages'];
            $totalChanges += $summary['changes_detected'];
        }

        $this->info(sprintf(
            'Weekly competitor monitoring selesai: %d website diperiksa, %d halaman diaudit, %d perubahan terdeteksi.',
            $competitors->count(),
            $totalAudited,
            $totalChanges,
        ));

        return self::SUCCESS;
    }
}
