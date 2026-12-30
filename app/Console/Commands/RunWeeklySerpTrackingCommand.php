<?php

namespace App\Console\Commands;

use App\Models\KeywordInventoryItem;
use App\Models\KeywordSerpSnapshot;
use App\Services\Serp\SerpProviderConfigService;
use App\Services\Serp\SerpProviderManager;
use App\Services\Serp\SerpSnapshotService;
use Illuminate\Console\Command;

/**
 * Scheduled Weekly SERP Tracking Engine.
 *
 * Strictly safe by default:
 * - Never runs when SERP provider is disabled or unconfigured.
 * - Strictly honors monthly platform SERP quota.
 * - Idempotent: skips keywords already checked in the same search context within the last 6 days (unless --force).
 */
class RunWeeklySerpTrackingCommand extends Command
{
    protected $signature = 'app:run-weekly-serp-tracking
        {--website= : Batasi ke website_id tertentu}
        {--country=ID : Kode negara (default ID)}
        {--language=id : Kode bahasa (default id)}
        {--device=desktop : Perangkat (desktop atau mobile)}
        {--limit=50 : Maksimum keyword yang diperiksa per eksekusi}
        {--force : Abaikan jeda 6 hari per konteks pencarian}';

    protected $description = 'Jalankan pemantauan ranking SERP mingguan secara terjadwal dan aman untuk keyword aktif.';

    public function handle(
        SerpProviderConfigService $config,
        SerpProviderManager $providerManager,
        SerpSnapshotService $snapshotService,
    ): int {
        $provider = $providerManager->activeProvider();
        if (! $config->isEnabled() || ! $provider->isConfigured()) {
            $this->info('Weekly SERP tracking dilewati: SERP provider belum diaktifkan atau belum dikonfigurasi oleh Master Admin.');

            return self::SUCCESS;
        }

        $country = strtoupper(trim((string) $this->option('country') ?: 'ID'));
        $language = strtolower(trim((string) $this->option('language') ?: 'id'));
        $device = in_array(strtolower((string) $this->option('device')), ['desktop', 'mobile'], true)
            ? strtolower((string) $this->option('device'))
            : 'desktop';
        $maxItems = max(1, min(500, (int) $this->option('limit')));
        $force = (bool) $this->option('force');
        $websiteId = $this->option('website') ? (int) $this->option('website') : null;

        $keywords = KeywordInventoryItem::query()
            ->with('website')
            ->whereIn('status', ['active', 'monitoring'])
            ->when($websiteId !== null, fn ($q) => $q->where('website_id', $websiteId))
            ->orderByRaw('CASE WHEN last_serp_checked_at IS NULL THEN 0 ELSE 1 END ASC')
            ->orderBy('last_serp_checked_at')
            ->limit($maxItems)
            ->get();

        $checked = 0;
        $skippedRecent = 0;
        $failed = 0;
        $quotaStopped = false;
        $recentCutoff = now()->subDays(6);

        foreach ($keywords as $item) {
            if (! $config->hasRemainingQuota()) {
                $quotaStopped = true;
                break;
            }

            if (! $force) {
                $hasRecent = KeywordSerpSnapshot::query()
                    ->where('keyword_inventory_item_id', $item->id)
                    ->where('status', 'completed')
                    ->where('country', $country)
                    ->where('language', $language)
                    ->where('device', $device)
                    ->where('checked_at', '>=', $recentCutoff)
                    ->exists();

                if ($hasRecent) {
                    $skippedRecent++;

                    continue;
                }
            }

            $outcome = $snapshotService->captureFromProvider(
                item: $item,
                country: $country,
                language: $language,
                device: $device,
            );

            if ($outcome['ok']) {
                $checked++;
            } else {
                $failed++;
            }
        }

        $this->info(sprintf(
            'Weekly SERP tracking selesai [%s/%s/%s]: %d diperiksa, %d dilewati (<6 hari), %d gagal%s.',
            $country,
            $language,
            $device,
            $checked,
            $skippedRecent,
            $failed,
            $quotaStopped ? ' (berhenti karena batas kuota bulanan tercapai)' : ''
        ));

        return self::SUCCESS;
    }
}
