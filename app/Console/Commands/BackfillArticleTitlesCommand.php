<?php

namespace App\Console\Commands;

use App\Services\Articles\ArticleTitleBackfillService;
use Illuminate\Console\Command;

class BackfillArticleTitlesCommand extends Command
{
    protected $signature = 'app:backfill-article-titles {--limit=100 : Maximum number of untitled articles to process}';

    protected $description = 'Backfill missing titles for existing articles via WordPress REST API, HTML title, Open Graph, or H1 without overwriting existing titles';

    public function handle(ArticleTitleBackfillService $backfillService): int
    {
        $limit = max(1, min((int) $this->option('limit'), 500));
        $summary = $backfillService->backfill(actor: null, limit: $limit);

        $this->info(sprintf(
            'Backfill selesai: scanned=%d, updated=%d, failed=%d',
            $summary['scanned'],
            $summary['updated'],
            $summary['failed']
        ));

        if ($summary['sources'] !== []) {
            $pairs = [];
            foreach ($summary['sources'] as $source => $count) {
                $pairs[] = "{$source}={$count}";
            }
            $this->line('Sumber judul: '.implode(', ', $pairs));
        }

        if ($summary['failed_articles'] !== []) {
            $this->warn('Artikel gagal diambil judulnya:');
            $this->table(
                ['Article ID', 'URL', 'Reason'],
                array_map(
                    static fn (array $item): array => [(string) $item['id'], $item['url'], $item['reason']],
                    $summary['failed_articles']
                )
            );
        }

        return self::SUCCESS;
    }
}
