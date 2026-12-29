<?php

namespace Tests\Feature;

use App\Enums\WebsitePlatform;
use App\Models\Article;
use App\Models\User;
use App\Models\Website;
use App\Services\Platforms\GenericWebsiteConnector;
use App\Services\Platforms\WebsiteConnectorFactory;
use App\Services\Platforms\WordPressConnector;
use App\Services\Seo\Crawler\DnsResolverInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GenericWebsiteConnectorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(DnsResolverInterface::class, static fn () => new class implements DnsResolverInterface
        {
            public function resolveAll(string $host): array
            {
                return match (strtolower($host)) {
                    'laravel-site.example.test', 'spa-site.example.test', 'wp-site.example.test' => ['93.184.216.34'],
                    'private-target.example.test' => ['127.0.0.1'],
                    'metadata-target.example.test' => ['169.254.169.254'],
                    default => [],
                };
            }
        });
    }

    public function test_connector_factory_selects_wordpress_or_generic_connector_accurately(): void
    {
        $factory = app(WebsiteConnectorFactory::class);

        $wp = new Website(['platform' => WebsitePlatform::WordPress]);
        $laravel = new Website(['platform' => WebsitePlatform::Laravel]);
        $nextjs = new Website(['platform' => WebsitePlatform::NextJs]);

        $this->assertInstanceOf(WordPressConnector::class, $factory->forWebsite($wp));
        $this->assertInstanceOf(GenericWebsiteConnector::class, $factory->forWebsite($laravel));
        $this->assertInstanceOf(GenericWebsiteConnector::class, $factory->forWebsite($nextjs));
    }

    public function test_generic_connector_reads_public_metadata_headings_sitemap_and_flags_js_rendering_limits(): void
    {
        $admin = User::factory()->admin()->create();

        $laravelSite = Website::query()->create([
            'name' => 'Laravel Portal',
            'domain' => 'laravel-site.example.test',
            'base_url' => 'https://laravel-site.example.test',
            'platform' => WebsitePlatform::Laravel,
            'seo_plugin' => 'none',
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $spaSite = Website::query()->create([
            'name' => 'React SPA',
            'domain' => 'spa-site.example.test',
            'base_url' => 'https://spa-site.example.test',
            'platform' => WebsitePlatform::React,
            'seo_plugin' => 'none',
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $sitemapXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>https://laravel-site.example.test/blog/keamanan-web</loc></url>
  <url><loc>https://laravel-site.example.test/tentang-kami</loc></url>
</urlset>
XML;

        Http::fake([
            'https://laravel-site.example.test/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://laravel-site.example.test/sitemap.xml' => Http::response($sitemapXml, 200, ['Content-Type' => 'application/xml']),
            'https://laravel-site.example.test*' => Http::response(
                '<!doctype html><html lang="id"><head><title>Portal Keamanan Laravel</title><meta name="description" content="Panduan keamanan web modern untuk perusahaan."><link rel="canonical" href="https://laravel-site.example.test/"><meta name="robots" content="index,follow"><meta property="og:type" content="article"></head><body><article><h1>Portal Keamanan Laravel</h1><h2>Langkah Utama</h2><p>'.str_repeat('Konten edukasi keamanan web yang lengkap. ', 15).'</p></article></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
            'https://spa-site.example.test/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://spa-site.example.test/sitemap.xml' => Http::response('', 404),
            'https://spa-site.example.test*' => Http::response(
                '<!doctype html><html><head><title>React App</title></head><body><div id="root"></div><script src="/bundle.js"></script></body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $connector = app(GenericWebsiteConnector::class);
        $page = $connector->inspectPage('https://laravel-site.example.test/');

        $this->assertTrue($page['ok']);
        $this->assertSame(200, $page['http_status']);
        $this->assertSame('Portal Keamanan Laravel', $page['title']);
        $this->assertSame('Panduan keamanan web modern untuk perusahaan.', $page['meta_description']);
        $this->assertSame('https://laravel-site.example.test/', $page['canonical']);
        $this->assertSame('index,follow', $page['robots']);
        $this->assertSame(['Portal Keamanan Laravel'], $page['h1']);
        $this->assertSame('article', $page['content_type']);
        $this->assertFalse($page['js_rendering_warning']);

        $syncResult = $connector->syncWebsite($laravelSite, $admin);
        $this->assertSame('completed', $syncResult['status']);
        $this->assertSame(2, $syncResult['pages_discovered']);
        $this->assertSame(2, $syncResult['articles_synced']);

        // Distinct content type classification: /blog/* -> post, /tentang-kami -> page
        $blog = Article::query()->where('normalized_url', 'https://laravel-site.example.test/blog/keamanan-web')->firstOrFail();
        $about = Article::query()->where('normalized_url', 'https://laravel-site.example.test/tentang-kami')->firstOrFail();
        $this->assertSame('post', $blog->wp_post_type);
        $this->assertSame('page', $about->wp_post_type);

        // SPA detection flags honest JS-rendering limitation
        $spaResult = $connector->syncWebsite($spaSite, $admin);
        $this->assertSame('completed', $spaResult['status']);
        $this->assertNotEmpty($spaResult['limitations']);
    }

    public function test_generic_connector_blocks_ssrf_localhost_private_ip_and_cloud_metadata(): void
    {
        config()->set('seo.allowed_hosts', ['private-target.example.test', 'metadata-target.example.test']);
        $connector = app(GenericWebsiteConnector::class);

        $localhost = $connector->inspectPage('http://127.0.0.1/secret');
        $this->assertFalse($localhost['ok']);

        $privateDns = $connector->inspectPage('https://private-target.example.test/');
        $this->assertFalse($privateDns['ok']);

        $metadata = $connector->inspectPage('https://metadata-target.example.test/latest/meta-data/');
        $this->assertFalse($metadata['ok']);
    }
}
