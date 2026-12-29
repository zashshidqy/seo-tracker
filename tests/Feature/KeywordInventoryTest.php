<?php

namespace Tests\Feature;

use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Enums\WebsitePlatform;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\KeywordInventoryItem;
use App\Models\User;
use App\Models\Website;
use App\Services\Keywords\UnconfiguredCompetitorProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeywordInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_keyword_inventory_isolates_websites_syncs_gsc_and_internal_and_allows_manual_without_gsc(): void
    {
        $admin = User::factory()->admin()->create();
        $staffA = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $siteA = Website::query()->create([
            'name' => 'Site A',
            'domain' => 'site-a.example.test',
            'base_url' => 'https://site-a.example.test',
            'platform' => WebsitePlatform::WordPress,
            'gsc_property_url' => 'https://site-a.example.test/',
            'status' => 'active',
            'created_by' => $admin->id,
        ]);
        $siteB = Website::query()->create([
            'name' => 'Site B',
            'domain' => 'site-b.example.test',
            'base_url' => 'https://site-b.example.test',
            'platform' => WebsitePlatform::Laravel,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);
        $siteA->users()->attach($staffA->id, ['access_role' => 'editor']);

        // Seed GSC run for Site A
        $gscConn = GscConnection::factory()->create([
            'website_id' => $siteA->id,
            'user_id' => $admin->id,
            'property_url' => 'https://site-a.example.test/',
        ]);
        $run = GscSyncRun::factory()->create([
            'website_id' => $siteA->id,
            'connection_id' => $gscConn->id,
            'property_url' => 'https://site-a.example.test/',
            'dimension_schema' => ['query', 'page'],
            'status' => SyncStatus::Completed,
        ]);
        GscPerformanceRow::factory()->create([
            'connection_id' => $gscConn->id,
            'sync_run_id' => $run->id,
            'property_url' => 'https://site-a.example.test/',
            'dimension_schema' => ['query', 'page'],
            'dimensions' => ['query' => 'jasa cctv cikarang', 'page' => 'https://site-a.example.test/cctv'],
            'clicks' => 120,
            'impressions' => 2400,
            'ctr' => 0.05,
            'position' => 4.5,
        ]);

        // Seed internal article keyword for Site A
        Article::factory()->create([
            'website_id' => $siteA->id,
            'created_by' => $admin->id,
            'normalized_url' => 'https://site-a.example.test/firewall',
            'focus_keyword' => 'firewall kantor',
        ]);

        // Sync Site A keywords
        $this->actingAs($staffA)
            ->post(route('keyword-inventory.sync'), ['website_id' => $siteA->id])
            ->assertRedirect();

        $this->assertDatabaseHas('keyword_inventory_items', [
            'website_id' => $siteA->id,
            'keyword' => 'jasa cctv cikarang',
            'data_source' => KeywordDataSource::Gsc->value,
            'clicks' => 120,
            'impressions' => 2400,
        ]);
        $this->assertDatabaseHas('keyword_inventory_items', [
            'website_id' => $siteA->id,
            'keyword' => 'firewall kantor',
            'data_source' => KeywordDataSource::InternalAnalysis->value,
            'clicks' => null,
        ]);

        // Manual keyword on Site B (without GSC and without Yoast!) — by Admin
        $this->actingAs($admin)
            ->post(route('keyword-inventory.store'), [
                'website_id' => $siteB->id,
                'keyword' => 'aplikasi laravel custom',
                'category' => KeywordCategory::Commercial->value,
            ])
            ->assertRedirect();

        $siteBItem = KeywordInventoryItem::query()->where('website_id', $siteB->id)->firstOrFail();
        $this->assertNull($siteBItem->clicks); // Never fabricated!

        // Multi-website isolation: staffA cannot view Site B's keyword detail or sync Site B
        $this->actingAs($staffA)->get(route('keyword-inventory.show', $siteBItem))->assertForbidden();
        $this->actingAs($staffA)->post(route('keyword-inventory.sync'), ['website_id' => $siteB->id])->assertForbidden();

        // AJAX search returns only Site A keywords
        $this->actingAs($staffA)
            ->getJson(route('keyword-inventory.search', ['website_id' => $siteA->id, 'q' => 'cctv']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonFragment(['keyword' => 'jasa cctv cikarang']);

        // Detail page shows honest competitor unavailable message & supports manual competitor input
        $siteAItem = KeywordInventoryItem::query()->where('website_id', $siteA->id)->where('keyword', 'jasa cctv cikarang')->firstOrFail();
        $this->actingAs($staffA)
            ->get(route('keyword-inventory.show', $siteAItem))
            ->assertOk()
            ->assertSee(UnconfiguredCompetitorProvider::UNAVAILABLE_MESSAGE);

        $this->actingAs($staffA)
            ->post(route('keyword-inventory.competitors.store', $siteAItem), [
                'competitor_domain' => 'https://kompetitor-a.example/page',
                'notes' => 'Muncul di halaman pertama',
            ])
            ->assertRedirect(route('keyword-inventory.show', $siteAItem));

        $this->assertDatabaseHas('keyword_competitors', [
            'website_id' => $siteA->id,
            'keyword_inventory_item_id' => $siteAItem->id,
            'competitor_domain' => 'kompetitor-a.example',
            'provider' => 'manual',
        ]);
    }
}
