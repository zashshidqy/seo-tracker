<?php

namespace Tests\Feature;

use App\Enums\AuditStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\Company;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteChangeLog;
use App\Services\Seo\Crawler\DnsResolverInterface;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CompetitorFeatureParityTest extends TestCase
{
    use RefreshDatabase;

    private function mockPublicDns(): void
    {
        $this->app->bind(DnsResolverInterface::class, static fn () => new class implements DnsResolverInterface
        {
            public function resolveAll(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    private function setupWorkspace(): array
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $company = Company::query()->create([
            'name' => 'PT Asatech Indonesia',
            'slug' => 'pt-asatech-indonesia',
            'status' => 'active',
            'owner_user_id' => $admin->id,
        ]);
        $admin->forceFill(['active_company_id' => $company->id])->save();
        $company->users()->syncWithoutDetaching([$admin->id => ['role' => 'company_admin', 'is_active' => true]]);

        $own = Website::query()->create([
            'company_id' => $company->id,
            'ownership_type' => 'own',
            'name' => 'Asatech Web',
            'domain' => 'asatech.example',
            'base_url' => 'https://asatech.example',
            'platform' => 'wordpress',
            'status' => 'active',
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);

        return [$admin, $company, $own];
    }

    public function test_full_competitor_parity_add_crawl_audit_links_schema_performance_weekly_diff_compare_and_export(): void
    {
        $this->mockPublicDns();
        [$admin, $company, $own] = $this->setupWorkspace();

        // Seed 1 audited own page so Website Comparison & Content Gap have real baseline data
        $ownArticle = Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $own->id,
            'title' => 'Layanan Pasang CCTV Kantor Jakarta',
            'normalized_url' => 'https://asatech.example/layanan/cctv-kantor',
            'wp_post_type' => 'post',
            'is_active' => true,
        ]);
        Audit::factory()->create([
            'company_id' => $company->id,
            'article_id' => $ownArticle->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 70.0,
            'coverage_pct' => 100.0,
            'response_time_ms' => 950,
            'html_size_bytes' => 42000,
            'page_metrics' => [
                'title' => 'Layanan Pasang CCTV Kantor Jakarta',
                'h1' => 'Layanan Pasang CCTV Kantor',
                'h2_list' => ['Harga Paket CCTV'],
                'schema_types' => [],
                'internal_links_count' => 1,
                'internal_link_targets' => [],
                'external_links_count' => 0,
                'images_count' => 2,
                'images_missing_alt' => 1,
            ],
            'completed_at' => now(),
        ]);

        // 1. Add Competitor (no CMS login / no API key required)
        $this->actingAs($admin)
            ->post(route('competitors.store'), [
                'name' => 'Rival Security Co',
                'url' => 'https://rivalsecurity.example',
                'description' => 'Kompetitor utama keamanan jaringan & CCTV',
            ])
            ->assertRedirect();

        $competitor = Website::query()->competitors()->where('domain', 'rivalsecurity.example')->firstOrFail();
        $this->assertTrue($competitor->isCompetitor());

        // Competitor MUST NOT clutter Own Website switcher
        $ownOnlyList = app(WebsiteAccessService::class)->accessibleWebsites($admin, false);
        $this->assertTrue($ownOnlyList->contains('id', $own->id));
        $this->assertFalse($ownOnlyList->contains('id', $competitor->id));

        // 2. Crawl Competitor: faked robots.txt + sitemap.xml + 2 public HTML pages (with JSON-LD schema & internal links)
        $homeHtmlV1 = '<!doctype html><html lang="id"><head><title>Rival Security — Solusi Firewall & CCTV</title>'
            .'<meta name="description" content="Solusi keamanan jaringan firewall dan CCTV profesional untuk perusahaan Indonesia.">'
            .'<link rel="canonical" href="https://rivalsecurity.example/">'
            .'<script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization","name":"Rival Security"}</script>'
            .'</head><body><main><h1>Solusi Keamanan Jaringan & CCTV</h1><h2>Audit Firewall Enterprise</h2>'
            .'<p>'.str_repeat('Keamanan jaringan enterprise dan sistem monitoring kamera profesional. ', 20).'</p>'
            .'<a href="https://rivalsecurity.example/blog/panduan-firewall">Panduan Firewall</a>'
            .'</main></body></html>';

        $blogHtmlV1 = '<!doctype html><html lang="id"><head><title>Panduan Firewall Enterprise 2026</title>'
            .'<meta name="description" content="Panduan lengkap implementasi firewall enterprise untuk melindungi jaringan perusahaan Anda.">'
            .'<link rel="canonical" href="https://rivalsecurity.example/blog/panduan-firewall">'
            .'<script type="application/ld+json">{"@context":"https://schema.org","@type":"Article","headline":"Panduan Firewall"}</script>'
            .'</head><body><main><h1>Panduan Firewall Enterprise</h1><h2>Arsitektur Zero Trust</h2>'
            .'<p>'.str_repeat('Implementasi arsitektur zero trust dan segmentasi jaringan kantor modern. ', 20).'</p>'
            .'<a href="https://rivalsecurity.example/">Beranda</a>'
            .'</main></body></html>';

        $sitemapXml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .'<url><loc>https://rivalsecurity.example/</loc></url>'
            .'<url><loc>https://rivalsecurity.example/blog/panduan-firewall</loc></url>'
            .'</urlset>';

        $blogHtmlV2 = '<!doctype html><html lang="id"><head><title>Panduan Firewall Enterprise Terbaru Edisi 2026</title>'
            .'<meta name="description" content="Panduan lengkap implementasi firewall enterprise untuk melindungi jaringan perusahaan Anda.">'
            .'<link rel="canonical" href="https://rivalsecurity.example/blog/panduan-firewall">'
            .'<script type="application/ld+json">{"@context":"https://schema.org","@type":"Article","headline":"Panduan Firewall"}</script>'
            .'</head><body><main><h1>Panduan Firewall Enterprise</h1><h2>Arsitektur Zero Trust</h2><h2>Checklist Keamanan Cloud</h2>'
            .'<p>'.str_repeat('Konten baru diperbarui tentang keamanan cloud firewall dan proteksi DDoS enterprise. ', 25).'</p>'
            .'<a href="https://rivalsecurity.example/">Beranda</a>'
            .'</main></body></html>';

        Http::fake([
            'https://rivalsecurity.example/robots.txt' => Http::response("User-agent: *\nAllow: /\nSitemap: https://rivalsecurity.example/sitemap.xml\n", 200),
            'https://rivalsecurity.example/sitemap.xml' => Http::response($sitemapXml, 200, ['Content-Type' => 'application/xml']),
            'https://rivalsecurity.example' => Http::response($homeHtmlV1, 200, ['Content-Type' => 'text/html']),
            'https://rivalsecurity.example/' => Http::response($homeHtmlV1, 200, ['Content-Type' => 'text/html']),
            'https://rivalsecurity.example/blog/panduan-firewall' => Http::sequence()
                ->push($blogHtmlV1, 200, ['Content-Type' => 'text/html'])
                ->push($blogHtmlV2, 200, ['Content-Type' => 'text/html']),
        ]);

        $this->actingAs($admin)
            ->post(route('competitors.crawl', $competitor))
            ->assertRedirect(route('competitors.show', $competitor));

        $competitor->refresh();
        $this->assertSame('accessible', $competitor->robots_status);
        $this->assertSame('https://rivalsecurity.example/sitemap.xml', $competitor->sitemap_url);
        $this->assertGreaterThanOrEqual(2, Article::query()->where('website_id', $competitor->id)->count());

        // 3. Open Competitor Article & all 7 Parity Tabs
        $compBlog = Article::query()
            ->where('website_id', $competitor->id)
            ->where('normalized_url', 'like', '%panduan-firewall%')
            ->firstOrFail();

        $this->assertNotNull($compBlog->latestAudit);
        $this->assertContains('Article', $compBlog->latestAudit->page_metrics['schema_types'] ?? []);
        $this->assertSame('Crawlable (Google Index Status Unknown)', $compBlog->latestAudit->page_metrics['indexability_label'] ?? null);

        $this->actingAs($admin)->get(route('articles.show', $compBlog))->assertOk()->assertSee('Temuan Audit SEO Mandiri');

        foreach (['overview', 'audit', 'pages', 'keywords', 'links-schema', 'performance', 'history'] as $tab) {
            $this->actingAs($admin)
                ->get(route('competitors.show', ['website' => $competitor, 'tab' => $tab]))
                ->assertOk()
                ->assertSee('Private Search Performance Data');
        }

        // 4. Weekly Re-crawl detects real Title + Heading + Content changes (free, no paid SERP API)
        $this->artisan('app:monitor-competitor-changes --website='.$competitor->id)
            ->expectsOutputToContain('Weekly competitor monitoring selesai')
            ->assertExitCode(0);

        $changeTypes = WebsiteChangeLog::query()->where('website_id', $competitor->id)->pluck('change_type')->all();
        $this->assertContains('title_changed', $changeTypes);
        $this->assertContains('headings_changed', $changeTypes);
        $this->assertContains('content_updated', $changeTypes);

        // 5. Compare My Website + Content Gap + Prioritized Recommendations
        $this->actingAs($admin)
            ->get(route('competitors.compare', $competitor))
            ->assertOk()
            ->assertSee('Website-Level Comparison')
            ->assertSee('Missing Topics on Own Website')
            ->assertSee('Prioritized Recommendation Engine')
            ->assertSee('Private Search Performance Data — Not Available');

        // 6. Export Competitor Comparison Report (Markdown)
        $export = $this->actingAs($admin)->get(route('competitors.export', $competitor));
        $export->assertOk();
        $this->assertStringContainsString('text/markdown', (string) $export->headers->get('Content-Type'));
        $this->assertStringContainsString('Competitor Comparison Report', (string) $export->getContent());

        // 7. Tenant isolation: user from another company cannot access this competitor
        $otherUser = User::factory()->management()->create(['is_active' => true]);
        $otherCompany = Company::query()->create(['name' => 'PT Lain', 'slug' => 'pt-lain', 'status' => 'active', 'owner_user_id' => $otherUser->id]);
        $otherUser->forceFill(['active_company_id' => $otherCompany->id])->save();
        $otherCompany->users()->syncWithoutDetaching([$otherUser->id => ['role' => 'company_admin', 'is_active' => true]]);

        $this->actingAs($otherUser)->get(route('competitors.show', $competitor))->assertForbidden();
        $this->actingAs($otherUser)->get(route('competitors.compare', $competitor))->assertForbidden();
        $this->actingAs($otherUser)->get(route('competitors.export', $competitor))->assertForbidden();
    }
}
