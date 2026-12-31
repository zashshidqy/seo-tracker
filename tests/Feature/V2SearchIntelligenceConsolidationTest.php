<?php

namespace Tests\Feature;

use App\Console\Commands\DispatchScheduledGscSyncCommand;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\KeywordInventoryItem;
use App\Models\KeywordPageAppearance;
use App\Models\User;
use App\Models\Website;
use App\Services\Keywords\KeywordInventoryService;
use App\Services\Serp\SerpSnapshotService;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class V2SearchIntelligenceConsolidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduled_gsc_sync_includes_query_page_preset_and_populates_own_pages(): void
    {
        $this->assertContains(
            GscDimensionPreset::QueryPagePerformance,
            DispatchScheduledGscSyncCommand::defaultPresets()
        );
        $this->assertSame(['query', 'page'], GscDimensionPreset::QueryPagePerformance->dimensions());

        $user = User::factory()->masterAdmin()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($user, 'PT Search Intel');

        $website = Website::query()->create([
            'company_id' => $company->id,
            'name' => 'Asatech',
            'domain' => 'asatechid.com',
            'base_url' => 'https://asatechid.com',
            'gsc_property_url' => 'https://asatechid.com/',
            'status' => 'active',
            'created_by' => $user->id,
        ]);
        $website->users()->syncWithoutDetaching([$user->id => ['access_role' => 'owner']]);

        Article::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'title' => 'Layanan Website Profesional',
            'url' => 'https://asatechid.com/jasa-website',
            'normalized_url' => 'https://asatechid.com/jasa-website',
            'normalized_url_hash' => Article::hashNormalizedUrl('https://asatechid.com/jasa-website'),
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $connection = GscConnection::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'user_id' => $user->id,
            'google_email' => 'seo@asatechid.com',
            'property_url' => 'https://asatechid.com/',
            'encrypted_token' => encrypt('test-token'),
            'auth_mode' => 'oauth',
            'connection_status' => 'connected',
            'connected_at' => now(),
        ]);

        $run = GscSyncRun::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'connection_id' => $connection->id,
            'property_url' => 'https://asatechid.com/',
            'report_type' => GscReportType::Web,
            'start_date' => now()->subDays(28)->toDateString(),
            'end_date' => now()->subDays(2)->toDateString(),
            'dimension_schema' => ['query', 'page'],
            'status' => SyncStatus::Completed,
            'source' => 'gsc_api',
            'rows_received' => 2,
            'completed_at' => now(),
        ]);

        foreach ([
            ['query' => 'jasa pembuatan website', 'page' => 'https://asatechid.com/jasa-website', 'clicks' => 45, 'impressions' => 600, 'position' => 4.2],
            ['query' => 'jasa pembuatan website', 'page' => 'https://asatechid.com/harga-website', 'clicks' => 12, 'impressions' => 220, 'position' => 9.8],
        ] as $row) {
            $dims = ['query' => $row['query'], 'page' => $row['page']];
            GscPerformanceRow::query()->create([
                'connection_id' => $connection->id,
                'sync_run_id' => $run->id,
                'property_url' => 'https://asatechid.com/',
                'property_hash' => GscPerformanceRow::hashProperty('https://asatechid.com/'),
                'report_type' => GscReportType::Web->value,
                'start_date' => $run->start_date,
                'end_date' => $run->end_date,
                'dimension_schema' => ['query', 'page'],
                'dimensions' => $dims,
                'dimensions_hash' => GscPerformanceRow::hashDimensions(['query', 'page'], $dims),
                'clicks' => $row['clicks'],
                'impressions' => $row['impressions'],
                'ctr' => $row['clicks'] / $row['impressions'],
                'position' => $row['position'],
            ]);
        }

        $summary = app(KeywordInventoryService::class)->syncForWebsite($website, $user);
        $this->assertSame(1, $summary['synced_gsc']);

        $item = KeywordInventoryItem::query()
            ->where('website_id', $website->id)
            ->where('keyword', 'jasa pembuatan website')
            ->firstOrFail();

        $this->assertSame('https://asatechid.com/jasa-website', $item->page_url);
        $this->assertSame(2, KeywordPageAppearance::query()->where('keyword_inventory_item_id', $item->id)->count());
    }

    public function test_keyword_inventory_ui_displays_domain_group_badges_and_marketplace_filter_toggle(): void
    {
        $user = User::factory()->masterAdmin()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($user, 'PT SERP UI');

        $website = Website::query()->create([
            'company_id' => $company->id,
            'name' => 'MySite',
            'domain' => 'mysite.id',
            'base_url' => 'https://mysite.id',
            'status' => 'active',
            'created_by' => $user->id,
        ]);
        $website->users()->syncWithoutDetaching([$user->id => ['access_role' => 'owner']]);

        $item = KeywordInventoryItem::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'keyword' => 'jasa seo jakarta',
            'keyword_hash' => KeywordInventoryItem::hashKeyword('jasa seo jakarta'),
            'status' => 'active',
        ]);

        app(SerpSnapshotService::class)->persistSnapshotResults($item, 'serper', [
            ['position' => 1, 'url' => 'https://kompetitor-seo.id/jasa-seo', 'title' => 'Kompetitor SEO #1', 'result_type' => 'organic'],
            ['position' => 2, 'url' => 'https://www.tokopedia.com/find/jasa-seo', 'title' => 'Tokopedia Jasa SEO', 'result_type' => 'organic'],
            ['position' => 3, 'url' => 'https://www.kompas.com/tekno/seo', 'title' => 'Berita SEO Kompas', 'result_type' => 'organic'],
            ['position' => 4, 'url' => 'https://www.mysite.id/jasa-seo-jakarta/', 'title' => 'MySite Jasa SEO', 'result_type' => 'organic'],
        ]);

        // All tab: shows all 4 rows with accurate domain_group badges (Marketplace, News / Media, Direct Competitor, Own Website)
        $allView = $this->actingAs($user)->get(route('keyword-inventory.show', [
            'keywordItem' => $item,
            'tab' => 'competitors',
            'serp_filter' => 'all',
        ]));
        $allView->assertOk();
        $allView->assertSee('Direct Competitor');
        $allView->assertSee('Marketplace');
        $allView->assertSee('News / Media');
        $allView->assertSee('Own Website');
        $allView->assertSee('Direct Competitors (1)');
        $allView->assertSee('Marketplace (1)');

        // Direct Competitors tab excludes marketplace by default & shows Include Marketplaces toggle
        $compView = $this->actingAs($user)->get(route('keyword-inventory.show', [
            'keywordItem' => $item,
            'tab' => 'competitors',
            'serp_filter' => 'competitors',
        ]));
        $compView->assertOk();
        $compView->assertSee('Kompetitor SEO #1');
        $compView->assertDontSee('Tokopedia Jasa SEO');
        $compView->assertSee('Include Marketplaces');

        // Enabling include_marketplaces=1 includes Tokopedia
        $compWithMp = $this->actingAs($user)->get(route('keyword-inventory.show', [
            'keywordItem' => $item,
            'tab' => 'competitors',
            'serp_filter' => 'competitors',
            'include_marketplaces' => 1,
        ]));
        $compWithMp->assertOk();
        $compWithMp->assertSee('Tokopedia Jasa SEO');
        $compWithMp->assertSee('Hide Marketplaces');
    }
}
