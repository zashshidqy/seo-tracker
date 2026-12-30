<?php

namespace Tests\Feature;

use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use App\Jobs\CrawlCompetitorWebsiteJob;
use App\Models\Company;
use App\Models\CompetitorDiscoveryRun;
use App\Models\KeywordInventoryItem;
use App\Models\User;
use App\Models\Website;
use App\Services\Discovery\AutonomousCompetitorDiscoveryService;
use App\Services\Discovery\DuckDuckGoDiscoveryProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AutonomousCompetitorDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private function setupOwnWebsite(): array
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $company = Company::query()->create([
            'name' => 'PT Asatech',
            'slug' => 'pt-asatech',
            'status' => 'active',
            'owner_user_id' => $admin->id,
        ]);
        $admin->forceFill(['active_company_id' => $company->id])->save();
        $company->users()->syncWithoutDetaching([$admin->id => ['role' => 'company_admin', 'is_active' => true]]);

        $own = Website::query()->create([
            'company_id' => $company->id,
            'ownership_type' => 'own',
            'name' => 'Asatech',
            'domain' => 'asatech.example',
            'base_url' => 'https://asatech.example',
            'platform' => 'wordpress',
            'status' => 'active',
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);

        foreach ([
            'jasa pasang cctv kantor',
            'harga instalasi jaringan lan',
            'cara setting firewall mikrotik',
            'asatech indonesia',
        ] as $idx => $kw) {
            KeywordInventoryItem::query()->create([
                'company_id' => $company->id,
                'website_id' => $own->id,
                'keyword' => $kw,
                'normalized_keyword' => $kw,
                'keyword_hash' => KeywordInventoryItem::hashKeyword($kw),
                'category' => KeywordCategory::Transactional,
                'data_source' => KeywordDataSource::Gsc,
                'impressions' => 500 - ($idx * 50),
                'clicks' => 20,
                'status' => 'active',
            ]);
        }

        return [$admin, $company, $own];
    }

    public function test_autonomous_discovery_extracts_keywords_scores_competitors_deduplicates_and_excludes_generics(): void
    {
        Queue::fake();
        [$admin, $company, $own] = $this->setupOwnWebsite();

        // Configure self-hosted SearXNG & fake lawful JSON responses
        config(['seo.discovery.searxng_url' => 'https://searx.local.test']);

        Http::fake([
            'https://searx.local.test/search*' => Http::response([
                'results' => [
                    ['url' => 'https://asatech.example/layanan', 'title' => 'Own Site (must be excluded)'],
                    ['url' => 'https://www.youtube.com/watch?v=123', 'title' => 'YouTube (generic excluded)'],
                    ['url' => 'https://id.wikipedia.org/wiki/CCTV', 'title' => 'Wikipedia (generic excluded)'],
                    ['url' => 'https://strong-rival.example/cctv', 'title' => 'Strong Rival'],
                    ['url' => 'https://www.strong-rival.example/jaringan', 'title' => 'Strong Rival WWW (dedup)'],
                ],
            ], 200),
        ]);

        // Zero manual competitor input — just click Discover Competitors!
        $this->actingAs($admin)
            ->post(route('competitors.discover'), ['run_mode' => 'sync'])
            ->assertRedirect(route('competitors.index', ['tab' => 'competitors']));

        $run = CompetitorDiscoveryRun::query()->latest('id')->firstOrFail();
        $this->assertSame(CompetitorDiscoveryRun::STATUS_COMPLETED, $run->status);
        $this->assertSame('searxng', $run->discovery_source);
        $this->assertSame(4, $run->keywords_analyzed);

        // Own domain & generic platforms MUST NOT be created as competitors
        $this->assertDatabaseMissing('websites', ['domain' => 'youtube.com', 'ownership_type' => 'competitor']);
        $this->assertDatabaseMissing('websites', ['domain' => 'id.wikipedia.org', 'ownership_type' => 'competitor']);

        // Strong rival appeared across all 4 seed keywords -> Strong Competitor + High confidence + deduplicated!
        $strong = Website::query()->competitors()->where('domain', 'strong-rival.example')->firstOrFail();
        $this->assertSame('strong_competitor', $strong->discovery_classification);
        $this->assertSame('high', $strong->discovery_confidence);
        $this->assertSame(4, $strong->discovery_overlap_count);
        $this->assertStringContainsString('4 keyword/topik', (string) $strong->discovery_reason);

        // Background crawl job was automatically dispatched for discovered competitor
        Queue::assertPushed(CrawlCompetitorWebsiteJob::class, fn ($job) => $job->websiteId === $strong->id);

        // Single occurrence MUST NEVER be classified as High confidence!
        $svc = app(AutonomousCompetitorDiscoveryService::class);
        $this->assertSame(['possible_competitor', 'low'], $svc->classifyAndScore(1));
        $this->assertSame(['relevant_competitor', 'medium'], $svc->classifyAndScore(2));
        $this->assertSame(['strong_competitor', 'high'], $svc->classifyAndScore(3));

        // Intent classification works transparently
        $this->assertSame('Brand', $svc->classifyIntent('asatech indonesia', $own));
        $this->assertSame('Transactional', $svc->classifyIntent('jasa pasang cctv kantor', $own));
        $this->assertSame('Informational', $svc->classifyIntent('cara setting firewall mikrotik', $own));

        // Exclude & Include controls work and persist cleanly
        $this->actingAs($admin)
            ->post(route('competitors.toggle-exclusion', $strong))
            ->assertRedirect(route('competitors.index', ['tab' => 'competitors']));

        $this->assertTrue($strong->fresh()->is_excluded);
        $this->assertSame('irrelevant', $strong->fresh()->discovery_classification);

        // All 6 unified Competitor Intelligence tabs render cleanly
        foreach (['overview', 'competitors', 'pages', 'keywords', 'changes', 'compare'] as $tab) {
            $this->actingAs($admin)
                ->get(route('competitors.index', ['tab' => $tab]))
                ->assertOk()
                ->assertSee('Competitor Intelligence')
                ->assertSee('Discover Competitors');
        }
    }

    public function test_discovery_falls_back_from_unavailable_searxng_to_free_duckduckgo_instant_api(): void
    {
        Queue::fake();
        [$admin] = $this->setupOwnWebsite();

        config(['seo.discovery.searxng_url' => 'https://down-searx.local.test']);

        Http::fake([
            'https://down-searx.local.test/search*' => Http::response([], 503),
            DuckDuckGoDiscoveryProvider::ENDPOINT.'*' => Http::response([
                'Heading' => 'Firewall Vendor',
                'AbstractURL' => 'https://ddg-discovered.example/firewall',
                'RelatedTopics' => [],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->post(route('competitors.discover'), ['run_mode' => 'sync'])
            ->assertRedirect(route('competitors.index', ['tab' => 'competitors']));

        $run = CompetitorDiscoveryRun::query()->latest('id')->firstOrFail();
        $this->assertSame('duckduckgo_instant', $run->discovery_source);
        $this->assertDatabaseHas('websites', [
            'domain' => 'ddg-discovered.example',
            'ownership_type' => 'competitor',
            'discovery_source' => 'duckduckgo_instant',
        ]);
    }
}
