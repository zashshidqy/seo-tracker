<?php

namespace Tests\Feature;

use App\Models\ApplicationSetting;
use App\Models\Article;
use App\Models\User;
use App\Services\Articles\ArticleTitleBackfillService;
use App\Services\Articles\ArticleTitleResolver;
use App\Services\Seo\Crawler\DnsResolverInterface;
use App\Services\Sitemap\SitemapImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArticleTitleResolutionTest extends TestCase
{
    use RefreshDatabase;

    private function setupAllowlistAndDns(string $host = 'blog.example.test'): void
    {
        ApplicationSetting::query()->updateOrCreate(
            ['key' => 'allowed_hosts'],
            ['value' => json_encode([$host], JSON_THROW_ON_ERROR), 'type' => 'json']
        );

        $this->app->bind(DnsResolverInterface::class, static fn () => new class($host) implements DnsResolverInterface
        {
            public function __construct(private readonly string $host) {}

            public function resolveAll(string $host): array
            {
                return strtolower($host) === strtolower($this->host) ? ['93.184.216.34'] : [];
            }
        });
    }

    public function test_title_priority_order_wp_rest_then_html_title_then_og_title_then_h1_then_null(): void
    {
        $this->setupAllowlistAndDns('blog.example.test');

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response('', 404),
            // 1. WP REST API returns title.rendered with HTML tags + entities
            'https://blog.example.test/wp-json/wp/v2/posts?slug=wp-rest-post*' => Http::response([
                [
                    'link' => 'https://blog.example.test/wp-rest-post/',
                    'slug' => 'wp-rest-post',
                    'title' => ['rendered' => 'CCTV &amp; Alarm &#8211; <strong>Panduan Lengkap</strong>'],
                ],
            ], 200),
            // 2. WP REST 404 -> HTML <title>
            'https://blog.example.test/wp-json/wp/v2/posts?slug=html-title-post*' => Http::response([], 404),
            'https://blog.example.test/wp-json/wp/v2/pages?slug=html-title-post*' => Http::response([], 404),
            'https://blog.example.test/html-title-post/' => Http::response(
                '<html><head><title>Judul Dari HTML &amp; Tag</title><meta property="og:title" content="OG Title"></head><body><h1>H1 Title</h1></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
            // 3. No WP REST, no <title> -> og:title fallback
            'https://blog.example.test/wp-json/wp/v2/posts?slug=og-only-post*' => Http::response([], 404),
            'https://blog.example.test/wp-json/wp/v2/pages?slug=og-only-post*' => Http::response([], 404),
            'https://blog.example.test/og-only-post/' => Http::response(
                '<html><head><meta property="og:title" content="Judul Dari Open Graph &#8217;26"></head><body><h1>H1 Cadangan</h1></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
            // 4. No WP REST, no <title>, no og:title -> H1 fallback
            'https://blog.example.test/wp-json/wp/v2/posts?slug=h1-only-post*' => Http::response([], 404),
            'https://blog.example.test/wp-json/wp/v2/pages?slug=h1-only-post*' => Http::response([], 404),
            'https://blog.example.test/h1-only-post/' => Http::response(
                '<html><head></head><body><article><h1>Judul Dari Heading Pertama</h1></article></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
            // 5. Missing title everywhere -> returns null (NEVER falls back to slug or URL)
            'https://blog.example.test/wp-json/wp/v2/posts?slug=no-title-post*' => Http::response([], 404),
            'https://blog.example.test/wp-json/wp/v2/pages?slug=no-title-post*' => Http::response([], 404),
            'https://blog.example.test/no-title-post/' => Http::response(
                '<html><head></head><body><p>Paragraf tanpa judul sama sekali.</p></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
        ]);

        $resolver = app(ArticleTitleResolver::class);

        $r1 = $resolver->resolveForUrl('https://blog.example.test/wp-rest-post/');
        $this->assertSame('wp_rest_api', $r1['source']);
        $this->assertSame('CCTV & Alarm – Panduan Lengkap', $r1['title']);

        $r2 = $resolver->resolveForUrl('https://blog.example.test/html-title-post/');
        $this->assertSame('html_title', $r2['source']);
        $this->assertSame('Judul Dari HTML & Tag', $r2['title']);

        $r3 = $resolver->resolveForUrl('https://blog.example.test/og-only-post/');
        $this->assertSame('og_title', $r3['source']);
        $this->assertSame('Judul Dari Open Graph ’26', $r3['title']);

        $r4 = $resolver->resolveForUrl('https://blog.example.test/h1-only-post/');
        $this->assertSame('h1', $r4['source']);
        $this->assertSame('Judul Dari Heading Pertama', $r4['title']);

        $r5 = $resolver->resolveForUrl('https://blog.example.test/no-title-post/');
        $this->assertNull($r5['title']);
        $this->assertNotSame('no-title-post', $r5['title']);
    }

    public function test_sitemap_import_populates_titles_preserves_existing_and_prevents_duplicates(): void
    {
        $this->setupAllowlistAndDns('blog.example.test');
        $staff = User::factory()->seoStaff()->create();

        // Pre-existing article with curated title (MUST be preserved)
        $curated = Article::factory()->create([
            'title' => 'Judul Kurasi Manual Tim SEO',
            'url' => 'https://blog.example.test/existing-curated/',
            'normalized_url' => 'https://blog.example.test/existing-curated',
            'normalized_url_hash' => Article::hashNormalizedUrl('https://blog.example.test/existing-curated'),
        ]);

        $sitemapXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url><loc>https://blog.example.test/existing-curated/</loc></url>
    <url><loc>https://blog.example.test/artikel-baru-wp/</loc></url>
    <url><loc>https://blog.example.test/artikel-fallback-html/</loc></url>
</urlset>
XML;

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response('', 404),
            'https://blog.example.test/sitemap.xml' => Http::response($sitemapXml, 200, ['Content-Type' => 'application/xml']),
            'https://blog.example.test/wp-json/wp/v2/posts?per_page=100*' => Http::response([
                [
                    'link' => 'https://blog.example.test/existing-curated/',
                    'title' => ['rendered' => 'Judul WP Tidak Boleh Menimpa'],
                ],
                [
                    'link' => 'https://blog.example.test/artikel-baru-wp/',
                    'title' => ['rendered' => 'Artikel Baru dari WordPress &amp; REST API'],
                ],
                [
                    'link' => 'https://blog.example.test/artikel-fallback-html/',
                    'title' => ['rendered' => ''],
                ],
            ], 200),
            'https://blog.example.test/wp-json/wp/v2/pages?per_page=100*' => Http::response([], 200),
            'https://blog.example.test/wp-json/wp/v2/posts?slug=artikel-fallback-html*' => Http::response([], 404),
            'https://blog.example.test/wp-json/wp/v2/pages?slug=artikel-fallback-html*' => Http::response([], 404),
            'https://blog.example.test/artikel-fallback-html/' => Http::response(
                '<html><head><title>Judul Artikel Fallback HTML</title></head><body><h1>Fallback</h1></body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $summary = app(SitemapImporter::class)->import('https://blog.example.test/sitemap.xml', $staff);

        $this->assertSame(2, $summary['imported']);
        $this->assertSame(1, $summary['skipped_duplicate']);
        $this->assertSame(3, Article::query()->count());

        // Existing title preserved verbatim
        $this->assertSame('Judul Kurasi Manual Tim SEO', $curated->fresh()->title);

        // New articles received real titles from WP REST API and HTML fallback
        $this->assertDatabaseHas('articles', [
            'normalized_url' => 'https://blog.example.test/artikel-baru-wp',
            'title' => 'Artikel Baru dari WordPress & REST API',
        ]);
        $this->assertDatabaseHas('articles', [
            'normalized_url' => 'https://blog.example.test/artikel-fallback-html',
            'title' => 'Judul Artikel Fallback HTML',
        ]);

        // Second import creates zero duplicates
        $secondSummary = app(SitemapImporter::class)->import('https://blog.example.test/sitemap.xml', $staff);
        $this->assertSame(0, $secondSummary['imported']);
        $this->assertSame(3, $secondSummary['skipped_duplicate']);
        $this->assertSame(3, Article::query()->count());
    }

    public function test_backfill_fills_missing_titles_preserves_existing_and_records_failures_without_duplicates(): void
    {
        $this->setupAllowlistAndDns('blog.example.test');
        $admin = User::factory()->admin()->create();

        $existing = Article::factory()->create([
            'title' => 'Judul Sudah Benar',
            'url' => 'https://blog.example.test/sudah-benar/',
            'normalized_url' => 'https://blog.example.test/sudah-benar',
            'normalized_url_hash' => Article::hashNormalizedUrl('https://blog.example.test/sudah-benar'),
        ]);

        $missingWp = Article::factory()->create([
            'title' => null,
            'url' => 'https://blog.example.test/kosong-wp/',
            'normalized_url' => 'https://blog.example.test/kosong-wp',
            'normalized_url_hash' => Article::hashNormalizedUrl('https://blog.example.test/kosong-wp'),
        ]);

        $missingFail = Article::factory()->create([
            'title' => '',
            'url' => 'https://blog.example.test/kosong-gagal/',
            'normalized_url' => 'https://blog.example.test/kosong-gagal',
            'normalized_url_hash' => Article::hashNormalizedUrl('https://blog.example.test/kosong-gagal'),
        ]);

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response('', 404),
            'https://blog.example.test/wp-json/wp/v2/posts?per_page=100*' => Http::response([
                [
                    'link' => 'https://blog.example.test/sudah-benar/',
                    'title' => ['rendered' => 'Jangan Timpa Judul Ini'],
                ],
                [
                    'link' => 'https://blog.example.test/kosong-wp/',
                    'title' => ['rendered' => 'Judul Hasil Backfill WP REST'],
                ],
            ], 200),
            'https://blog.example.test/wp-json/wp/v2/pages?per_page=100*' => Http::response([], 200),
            'https://blog.example.test/wp-json/wp/v2/posts?slug=kosong-gagal*' => Http::response([], 404),
            'https://blog.example.test/wp-json/wp/v2/pages?slug=kosong-gagal*' => Http::response([], 404),
            'https://blog.example.test/kosong-gagal/' => Http::response('<html><body>Tanpa judul</body></html>', 200, ['Content-Type' => 'text/html']),
        ]);

        // Test service + HTTP route + CLI
        $summary = app(ArticleTitleBackfillService::class)->backfill($admin);

        $this->assertSame(2, $summary['scanned']);
        $this->assertSame(1, $summary['updated']);
        $this->assertSame(1, $summary['failed']);
        $this->assertSame($missingFail->id, $summary['failed_articles'][0]['id']);

        $this->assertSame('Judul Sudah Benar', $existing->fresh()->title);
        $this->assertSame('Judul Hasil Backfill WP REST', $missingWp->fresh()->title);
        $this->assertSame('', (string) $missingFail->fresh()->title);
        $this->assertSame(3, Article::query()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'articles.titles_backfilled']);

        // HTTP route & CLI execute cleanly
        $this->actingAs($admin)
            ->post(route('articles.backfill-titles'))
            ->assertRedirect(route('articles.index'))
            ->assertSessionHas('status');

        $this->assertSame(0, Artisan::call('app:backfill-article-titles'));
    }

    public function test_manual_article_creation_resolves_title_when_blank_and_preserves_manual_title(): void
    {
        $this->setupAllowlistAndDns('blog.example.test');
        $staff = User::factory()->seoStaff()->create();

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response('', 404),
            'https://blog.example.test/wp-json/wp/v2/posts?slug=manual-auto-title*' => Http::response([
                [
                    'link' => 'https://blog.example.test/manual-auto-title/',
                    'slug' => 'manual-auto-title',
                    'title' => ['rendered' => 'Judul Otomatis Input Manual'],
                ],
            ], 200),
        ]);

        // Blank title -> auto-resolved
        $this->actingAs($staff)->post(route('articles.store'), [
            'url' => 'https://blog.example.test/manual-auto-title/',
            'title' => '',
            'is_active' => '1',
        ])->assertRedirect(route('articles.index'));

        $this->assertDatabaseHas('articles', [
            'normalized_url' => 'https://blog.example.test/manual-auto-title',
            'title' => 'Judul Otomatis Input Manual',
        ]);

        // Explicit manual title -> preserved without overriding
        $this->actingAs($staff)->post(route('articles.store'), [
            'url' => 'https://blog.example.test/manual-explicit-title/',
            'title' => 'Judul Manual Pilihan Staff',
            'is_active' => '1',
        ])->assertRedirect(route('articles.index'));

        $this->assertDatabaseHas('articles', [
            'normalized_url' => 'https://blog.example.test/manual-explicit-title',
            'title' => 'Judul Manual Pilihan Staff',
        ]);
    }
}
