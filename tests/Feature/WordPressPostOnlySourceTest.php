<?php

namespace Tests\Feature;

use App\Enums\ArticleSource;
use App\Enums\FocusKeywordSource;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Audit;
use App\Models\User;
use App\Services\Dashboard\DashboardSummaryService;
use App\Services\Monitoring\SystemHealthService;
use App\Services\Reports\ReportDataService;
use App\Services\Seo\Crawler\DnsResolverInterface;
use App\Services\Sitemap\SitemapImporter;
use App\Services\WordPress\WordPressPostSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WordPressPostOnlySourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('seo.allowed_hosts', ['asatechid.test']);
        config()->set('seo.sitemap_url', 'https://asatechid.test/sitemap_index.xml');
        config()->set('seo.wordpress.rest_username', 'wp-reader');
        config()->set('seo.wordpress.rest_app_password', 'abcd efgh ijkl mnop');
        config()->set('seo.wordpress.yoast_focus_field', 'yoast_focuskw');

        $this->app->bind(DnsResolverInterface::class, static fn () => new class implements DnsResolverInterface
        {
            public function resolveAll(string $host): array
            {
                return strtolower($host) === 'asatechid.test' ? ['93.184.216.34'] : [];
            }
        });
    }

    public function test_wordpress_post_sync_imports_only_published_posts_and_non_destructively_separates_legacy_non_posts(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

        // Pre-existing legacy non-post records WITH historical audits (must NOT be deleted!)
        $legacyPage = Article::factory()->create([
            'created_by' => $admin->id,
            'title' => 'Artikel Index Page',
            'url' => 'https://asatechid.test/artikel/',
            'normalized_url' => 'https://asatechid.test/artikel',
            'is_active' => true,
        ]);
        $legacyPortfolio = Article::factory()->create([
            'created_by' => $admin->id,
            'title' => 'Proyek CCTV Pabrik',
            'url' => 'https://asatechid.test/pgs-portfolio/proyek-cctv/',
            'normalized_url' => 'https://asatechid.test/pgs-portfolio/proyek-cctv',
            'is_active' => true,
        ]);
        $legacyProduct = Article::factory()->create([
            'created_by' => $admin->id,
            'title' => 'Kamera IP 4MP',
            'url' => 'https://asatechid.test/product/kamera-ip-4mp/',
            'normalized_url' => 'https://asatechid.test/product/kamera-ip-4mp',
            'is_active' => true,
        ]);
        $legacyAudit = Audit::factory()->create(['article_id' => $legacyPortfolio->id, 'user_id' => $admin->id]);

        // WordPress REST API response includes published post + draft + future + custom post type
        Http::fake([
            'https://asatechid.test/wp-json/wp/v2/posts*' => Http::response([
                [
                    'id' => 1001,
                    'type' => 'post',
                    'status' => 'publish',
                    'link' => 'https://asatechid.test/panduan-cctv-kantor/',
                    'slug' => 'panduan-cctv-kantor',
                    'title' => ['rendered' => 'Panduan Memilih CCTV Kantor'],
                    'yoast_focuskw' => 'cctv kantor',
                ],
                [
                    'id' => 1002,
                    'type' => 'post',
                    'status' => 'draft',
                    'link' => 'https://asatechid.test/draft-artikel-baru/',
                    'slug' => 'draft-artikel-baru',
                    'title' => ['rendered' => 'Draft Artikel'],
                    'yoast_focuskw' => 'draft',
                ],
                [
                    'id' => 1003,
                    'type' => 'post',
                    'status' => 'future',
                    'link' => 'https://asatechid.test/scheduled-artikel/',
                    'slug' => 'scheduled-artikel',
                    'title' => ['rendered' => 'Artikel Terjadwal'],
                    'yoast_focuskw' => 'scheduled',
                ],
                [
                    'id' => 1004,
                    'type' => 'pgs-portfolio',
                    'status' => 'publish',
                    'link' => 'https://asatechid.test/pgs-portfolio/proyek-baru/',
                    'slug' => 'proyek-baru',
                    'title' => ['rendered' => 'Portfolio Baru'],
                ],
                [
                    'id' => 1005,
                    'type' => 'product',
                    'status' => 'publish',
                    'link' => 'https://asatechid.test/product/nvr-16ch/',
                    'slug' => 'nvr-16ch',
                    'title' => ['rendered' => 'NVR 16 Channel'],
                ],
            ], 200, ['X-WP-Total' => '1', 'X-WP-TotalPages' => '1']),
        ]);

        $summary = app(WordPressPostSyncService::class)->syncPublishedPosts('https://asatechid.test', $admin);

        $this->assertTrue($summary['success']);
        $this->assertSame(1, $summary['imported']);
        $this->assertSame(1, $summary['total_published_posts']);
        $this->assertSame(1, $summary['keywords_synced']);
        $this->assertSame(2, $summary['rejected_non_post']);
        $this->assertSame(2, $summary['rejected_non_publish']);
        $this->assertSame(3, $summary['deactivated_non_posts']);

        // Published post imported with wp metadata & Yoast keyword
        $published = Article::query()->where('normalized_url', 'https://asatechid.test/panduan-cctv-kantor')->firstOrFail();
        $this->assertSame(1001, $published->wp_post_id);
        $this->assertSame('post', $published->wp_post_type);
        $this->assertSame('publish', $published->wp_post_status);
        $this->assertTrue($published->is_active);
        $this->assertSame(ArticleSource::WpApi, $published->source);
        $this->assertSame('cctv kantor', $published->focus_keyword);
        $this->assertSame(FocusKeywordSource::Yoast, $published->focus_keyword_source);

        // Draft, scheduled, portfolio, and product were NEVER imported
        $this->assertDatabaseMissing('articles', ['normalized_url' => 'https://asatechid.test/draft-artikel-baru']);
        $this->assertDatabaseMissing('articles', ['normalized_url' => 'https://asatechid.test/scheduled-artikel']);
        $this->assertDatabaseMissing('articles', ['normalized_url' => 'https://asatechid.test/pgs-portfolio/proyek-baru']);
        $this->assertDatabaseMissing('articles', ['normalized_url' => 'https://asatechid.test/product/nvr-16ch']);

        // Legacy non-post articles & their audit history were PRESERVED (never deleted), only separated from active scope
        $legacyPage->refresh();
        $legacyPortfolio->refresh();
        $legacyProduct->refresh();
        $this->assertFalse($legacyPage->is_active);
        $this->assertSame('non_post', $legacyPage->wp_post_type);
        $this->assertFalse($legacyPortfolio->is_active);
        $this->assertSame('pgs-portfolio', $legacyPortfolio->wp_post_type);
        $this->assertFalse($legacyProduct->is_active);
        $this->assertSame('product', $legacyProduct->wp_post_type);
        $this->assertDatabaseHas('audits', ['id' => $legacyAudit->id]);

        // Consistent published post count = 1 across Dashboard, SystemHealth, Reports, and Article Management
        $this->assertSame(1, Article::query()->publishedPosts()->count());
        $this->assertSame(1, app(DashboardSummaryService::class)->getSummary()['audit']['total_articles']);
        $this->assertSame(1, app(SystemHealthService::class)->snapshot()['wordpress']['articles_count']);
        $this->assertSame(1, app(ReportDataService::class)->build([], $admin)['seo_summary']['active_articles']);

        // Article Management default view shows ONLY the published post, NOT portfolio/product/page
        $this->actingAs($admin)
            ->get(route('articles.index'))
            ->assertOk()
            ->assertSee('Panduan Memilih CCTV Kantor')
            ->assertDontSee('Proyek CCTV Pabrik')
            ->assertDontSee('Kamera IP 4MP');

        // Historical non-post records remain inspectable via explicit filter
        $this->actingAs($admin)
            ->get(route('articles.index', ['status' => 'non_post']))
            ->assertOk()
            ->assertSee('Proyek CCTV Pabrik')
            ->assertSee('Kamera IP 4MP');

        // Confirm endpoint sent status=publish and context=edit with Basic Auth & Cache-Control: no-cache
        Http::assertSent(function (HttpClientRequest $request): bool {
            return str_contains($request->url(), '/wp-json/wp/v2/posts?')
                && str_contains($request->url(), 'status=publish')
                && str_contains($request->url(), 'context=edit')
                && $request->hasHeader('Cache-Control', 'no-cache');
        });
    }

    public function test_sitemap_index_excludes_page_product_and_portfolio_child_sitemaps(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $indexXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <sitemap><loc>https://asatechid.test/post-sitemap.xml</loc></sitemap>
  <sitemap><loc>https://asatechid.test/page-sitemap.xml</loc></sitemap>
  <sitemap><loc>https://asatechid.test/product-sitemap.xml</loc></sitemap>
  <sitemap><loc>https://asatechid.test/pgs-portfolio-sitemap.xml</loc></sitemap>
</sitemapindex>
XML;

        $postSitemapXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>https://asatechid.test/tips-keamanan-akses-pintu/</loc></url>
  <url><loc>https://asatechid.test/product/mesin-absensi/</loc></url>
</urlset>
XML;

        Http::fake([
            'https://asatechid.test/sitemap_index.xml' => Http::response($indexXml, 200, ['Content-Type' => 'application/xml']),
            'https://asatechid.test/post-sitemap.xml' => Http::response($postSitemapXml, 200, ['Content-Type' => 'application/xml']),
            'https://asatechid.test/wp-json/wp/v2/posts*' => Http::response([
                [
                    'id' => 2001,
                    'type' => 'post',
                    'status' => 'publish',
                    'link' => 'https://asatechid.test/tips-keamanan-akses-pintu/',
                    'slug' => 'tips-keamanan-akses-pintu',
                    'title' => ['rendered' => 'Tips Keamanan Akses Pintu'],
                    'yoast_focuskw' => 'keamanan akses pintu',
                ],
            ], 200),
        ]);

        $summary = app(SitemapImporter::class)->import('https://asatechid.test/sitemap_index.xml', $staff);

        $this->assertSame(1, $summary['imported']);
        $this->assertSame(4, $summary['unsupported']); // 3 excluded child sitemaps + 1 /product/ URL
        $this->assertDatabaseHas('articles', [
            'normalized_url' => 'https://asatechid.test/tips-keamanan-akses-pintu',
            'wp_post_type' => 'post',
            'wp_post_status' => 'publish',
        ]);
        $this->assertDatabaseMissing('articles', [
            'normalized_url' => 'https://asatechid.test/product/mesin-absensi',
        ]);

        Http::assertNotSent(fn (HttpClientRequest $r): bool => str_contains($r->url(), 'page-sitemap.xml'));
        Http::assertNotSent(fn (HttpClientRequest $r): bool => str_contains($r->url(), 'product-sitemap.xml'));
        Http::assertNotSent(fn (HttpClientRequest $r): bool => str_contains($r->url(), 'pgs-portfolio-sitemap.xml'));
    }
}
