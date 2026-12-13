<?php

namespace App\Console\Commands;

use App\Services\Articles\FocusKeywordSyncService;
use Illuminate\Console\Command;

class SyncYoastFocusKeywordsCommand extends Command
{
    protected $signature = 'app:sync-yoast-keywords
        {--limit=100 : Jumlah maksimal artikel aktif yang disinkronkan per eksekusi}';

    protected $description = 'Sinkronisasi Focus Keyphrase dari Yoast SEO WordPress REST API tanpa menghapus fallback manual';

    public function handle(FocusKeywordSyncService $syncService): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $summary = $syncService->syncBatch(actor: null, limit: $limit);

        $this->info(sprintf(
            'Sinkronisasi Yoast selesai: %d dipindai, %d Yoast aktif, %d fallback manual, %d kosong, %d metadata tidak tersedia, %d konflik Yoast vs manual.',
            $summary['scanned'],
            $summary['synced_yoast'],
            $summary['fallback_manual'],
            $summary['empty'],
            $summary['unavailable'],
            $summary['conflicts'],
        ));

        return self::SUCCESS;
    }
}
