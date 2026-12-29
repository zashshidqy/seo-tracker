<?php

namespace App\Console\Commands;

use App\Enums\WebsitePlatform;
use App\Enums\WebsiteVerificationMethod;
use App\Enums\WebsiteVerificationStatus;
use App\Models\ApplicationSetting;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\GscSyncRun;
use App\Models\Website;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillDefaultWebsiteCommand extends Command
{
    protected $signature = 'app:backfill-default-website {--dry-run : Preview affected records without modifying database}';

    protected $description = 'Backfill legacy single-website articles and GSC records into a default Website record safely.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $allowedHostsSetting = ApplicationSetting::query()->where('key', 'allowed_hosts')->first();
        $hosts = $allowedHostsSetting !== null
            ? (array) $allowedHostsSetting->typedValue()
            : (array) config('seo.allowed_hosts', []);

        $primaryHost = strtolower(trim((string) ($hosts[0] ?? '')));

        if ($primaryHost === '') {
            $sampleArticle = Article::query()->whereNotNull('normalized_url')->first();
            $primaryHost = strtolower((string) parse_url((string) ($sampleArticle?->normalized_url ?? ''), PHP_URL_HOST));
        }

        if ($primaryHost === '') {
            $this->warn('Tidak ada domain allowlist atau artikel existing untuk di-backfill.');

            return self::SUCCESS;
        }

        $unlinkedArticles = Article::query()->whereNull('website_id')->count();
        $unlinkedConnections = GscConnection::query()->whereNull('website_id')->count();
        $unlinkedSyncRuns = GscSyncRun::query()->whereNull('website_id')->count();

        $this->info("Domain default terdeteksi: {$primaryHost}");
        $this->line("- Artikel belum terhubung website: {$unlinkedArticles}");
        $this->line("- Koneksi GSC belum terhubung website: {$unlinkedConnections}");
        $this->line("- GSC Sync Runs belum terhubung website: {$unlinkedSyncRuns}");

        if ($dryRun) {
            $this->comment('[DRY-RUN] Tidak ada perubahan database yang dilakukan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($primaryHost): void {
            $activeGsc = GscConnection::query()->whereNull('disconnected_at')->latest('connected_at')->first();
            $sitemapSetting = ApplicationSetting::query()->where('key', 'sitemap_url')->first();

            $website = Website::query()->firstOrCreate(
                ['domain' => $primaryHost],
                [
                    'name' => config('seo.company_name') ?: $primaryHost,
                    'base_url' => 'https://'.$primaryHost,
                    'platform' => WebsitePlatform::WordPress,
                    'seo_plugin' => 'yoast',
                    'status' => 'active',
                    'verification_method' => $activeGsc ? WebsiteVerificationMethod::Gsc : null,
                    'verification_status' => $activeGsc ? WebsiteVerificationStatus::Verified : WebsiteVerificationStatus::Unverified,
                    'verified_at' => $activeGsc?->connected_at,
                    'gsc_property_url' => $activeGsc?->property_url,
                    'sitemap_url' => (string) ($sitemapSetting?->typedValue() ?: config('seo.sitemap_url', '')) ?: null,
                ]
            );

            Article::query()->whereNull('website_id')->update(['website_id' => $website->id]);
            GscConnection::query()->whereNull('website_id')->update(['website_id' => $website->id]);
            GscSyncRun::query()->whereNull('website_id')->update(['website_id' => $website->id]);

            $website->update([
                'articles_count' => Article::query()->where('website_id', $website->id)->where('is_active', true)->count(),
            ]);
        });

        $this->info('Backfill website default berhasil diselesaikan secara transaksional.');

        return self::SUCCESS;
    }
}
