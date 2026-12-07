<?php

namespace Tests\Unit;

use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use App\Services\Sitemap\SitemapParser;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class UrlAndSitemapTest extends TestCase
{
    public function test_url_normalizer_canonicalizes_conservatively_and_preserves_query(): void
    {
        $normalizer = new UrlNormalizer;

        $this->assertSame(
            'https://blog.example.test/posts/seo-guide?page=2&lang=id',
            $normalizer->normalize('  HTTPS://Blog.Example.Test:443/posts/seo-guide/?page=2&lang=id#section-1  ')
        );

        $this->assertSame(
            'http://example.test/',
            $normalizer->normalize('http://EXAMPLE.TEST:80')
        );
    }

    public function test_url_normalizer_rejects_dangerous_schemes_userinfo_and_non_standard_ports(): void
    {
        $normalizer = new UrlNormalizer;

        foreach ([
            'javascript:alert(1)',
            'file:///etc/passwd',
            'ftp://example.test/file.xml',
            'https://user:pass@example.test/article',
            'https://example.test:8080/article',
        ] as $unsafeUrl) {
            try {
                $normalizer->normalize($unsafeUrl);
                $this->fail("Expected InvalidArgumentException for URL: {$unsafeUrl}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_domain_allowlist_enforces_exact_host_boundaries_and_rejects_ips(): void
    {
        $service = new DomainAllowlistService(new UrlNormalizer);
        $allowlist = ['example.test', 'www.example.test', '*.docs.example.test'];

        $this->assertTrue($service->isHostAllowed('example.test', $allowlist));
        $this->assertTrue($service->isHostAllowed('WWW.EXAMPLE.TEST', $allowlist));
        $this->assertTrue($service->isHostAllowed('api.docs.example.test', $allowlist));

        // Boundary / spoofing / IP rejection checks
        $this->assertFalse($service->isHostAllowed('example.test.attacker.invalid', $allowlist));
        $this->assertFalse($service->isHostAllowed('notexample.test', $allowlist));
        $this->assertFalse($service->isHostAllowed('docs.example.test', $allowlist));
        $this->assertFalse($service->isHostAllowed('localhost', $allowlist));
        $this->assertFalse($service->isHostAllowed('127.0.0.1', $allowlist));
        $this->assertFalse($service->isHostAllowed('169.254.169.254', $allowlist));
    }

    public function test_sitemap_parser_parses_urlset_and_sitemapindex(): void
    {
        $parser = new SitemapParser;

        $urlset = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>https://blog.example.test/artikel-pertama</loc>
    <lastmod>2026-12-01</lastmod>
  </url>
</urlset>
XML;

        $parsed = $parser->parse($urlset);
        $this->assertSame('urlset', $parsed['type']);
        $this->assertCount(1, $parsed['items']);
        $this->assertSame('https://blog.example.test/artikel-pertama', $parsed['items'][0]['loc']);
        $this->assertSame('2026-12-01', $parsed['items'][0]['lastmod']);

        $index = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <sitemap>
    <loc>https://blog.example.test/wp-sitemap-posts-post-1.xml</loc>
  </sitemap>
</sitemapindex>
XML;

        $parsedIndex = $parser->parse($index);
        $this->assertSame('sitemapindex', $parsedIndex['type']);
        $this->assertSame('https://blog.example.test/wp-sitemap-posts-post-1.xml', $parsedIndex['items'][0]['loc']);
    }

    public function test_sitemap_parser_rejects_xxe_doctype_and_oversized_payloads(): void
    {
        $parser = new SitemapParser;

        $xxeXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE foo [
  <!ENTITY xxe SYSTEM "file:///etc/passwd">
]>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>&xxe;</loc></url>
</urlset>
XML;

        try {
            $parser->parse($xxeXml);
            $this->fail('Expected RuntimeException for XXE payload.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('XXE', $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $parser->parse('<urlset><url><loc>https://example.test/a</loc></url></urlset>', 10);
    }
}
