<?php

namespace Tests\Feature;

use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use App\Models\Article;
use App\Models\Company;
use App\Models\KeywordInventoryItem;
use App\Models\User;
use App\Models\Website;
use App\Services\Keywords\KeywordInventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeywordInventoryUxFixTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantWithSmartLock(): array
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $company = Company::query()->create([
            'name' => 'PT Smart Lock SEO',
            'slug' => 'pt-smart-lock-seo',
            'status' => 'active',
            'owner_user_id' => $admin->id,
        ]);
        $admin->forceFill(['active_company_id' => $company->id])->save();
        $company->users()->syncWithoutDetaching([$admin->id => ['role' => 'company_admin', 'is_active' => true]]);

        $website = Website::query()->create([
            'company_id' => $company->id,
            'ownership_type' => 'own',
            'name' => 'Asatech Test',
            'domain' => 'asatech.example',
            'base_url' => 'https://asatech.example',
            'platform' => 'wordpress',
            'status' => 'active',
            'verification_status' => 'verified',
            'verified_at' => now(),
            'created_by' => $admin->id,
        ]);

        $article = Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'title' => 'Smart Lock: Solusi Kunci Pintu Digital Modern',
            'url' => 'https://asatech.example/smart-lock-solusi',
            'normalized_url' => 'https://asatech.example/smart-lock-solusi',
            'focus_keyword' => 'smart lock',
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        $item = KeywordInventoryItem::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'article_id' => $article->id,
            'keyword' => 'smart lock',
            'keyword_hash' => KeywordInventoryItem::hashKeyword('smart lock'),
            'page_url' => $article->normalized_url,
            'category' => KeywordCategory::Commercial,
            'status' => 'active',
            'data_source' => KeywordDataSource::Gsc,
            'clicks' => 0,
            'impressions' => 148,
            'avg_position' => 6.26,
            'own_pages_count' => 0, // Historical stale 0 before sync
            'competitors_count' => 5,
            'created_by' => $admin->id,
        ]);

        return [$admin, $website, $article, $item];
    }

    public function test_keyword_inventory_fixes_breadcrumb_active_period_unsynced_card_and_own_pages_for_smart_lock(): void
    {
        [$admin, $website, $article, $item] = $this->createTenantWithSmartLock();

        $res = $this->actingAs($admin)
            ->get(route('keyword-inventory.index', ['website_id' => $website->id]))
            ->assertOk();

        // 1. Breadcrumb matches sidebar menu (Search Intelligence / Keyword Inventory)
        $res->assertSee('SEO TRACKER / Search Intelligence / Keyword Inventory');

        // 2. Active period is marked ("Semua Periode" active by default + indicator)
        $res->assertSee('is-period-active', false);
        $res->assertSee('Periode aktif:');
        $res->assertSee('Semua Periode');

        // 3. "belum tersinkron" is NOT inside Tren Menurun card (Tren Menurun uses "vs periode sebelumnya")
        $html = $res->getContent();
        $trenMenurunPos = strpos($html, 'Tren Menurun');
        $this->assertNotFalse($trenMenurunPos);
        $trenMenurunSnippet = substr($html, $trenMenurunPos, 650);
        $this->assertStringContainsString('vs periode sebelumnya', $trenMenurunSnippet);
        $this->assertStringNotContainsString('belum tersinkron', $trenMenurunSnippet);

        // 4. Collapsible filter panel & mobile/tablet drawer present
        $res->assertSee('data-filter-panel', false);
        $res->assertSee('data-drawer-open="nbSidebar"', false);

        // 5. "smart lock" shows Own Pages = 1 (never 0 when linked to an active article!)
        $this->assertSame(1, $item->effectiveOwnPagesCount());

        // Detail page Own Pages tab also renders the linked internal article cleanly
        $this->actingAs($admin)
            ->get(route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'own-pages']))
            ->assertOk()
            ->assertSee('SEO TRACKER / Search Intelligence / Keyword Inventory / smart lock')
            ->assertSee('Own Pages (1)')
            ->assertSee($article->title)
            ->assertSee('Artikel Internal Terkait');

        // Running KeywordInventoryService::syncForWebsite persists KeywordPageAppearance & own_pages_count = 1
        app(KeywordInventoryService::class)->syncForWebsite($website, $admin);
        $item->refresh();
        $this->assertSame(1, (int) $item->own_pages_count);
        $this->assertSame(1, $item->pageAppearances()->count());
    }
}
