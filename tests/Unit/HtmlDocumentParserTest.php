<?php

namespace Tests\Unit;

use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Parser\HtmlDocumentParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HtmlDocumentParserTest extends TestCase
{
    use RefreshDatabase;

    public function test_parses_wordpress_article_metadata_headings_images_and_links(): void
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Panduan Technical SEO WordPress untuk Perusahaan</title>
    <meta name="description" content="Pelajari langkah pemeriksaan technical SEO untuk website WordPress perusahaan secara sistematis.">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="https://blog.example.test/panduan-technical-seo">
    <meta property="og:title" content="Panduan Technical SEO WordPress">
    <meta property="og:description" content="Ringkasan OG panduan SEO.">
    <meta property="og:image" content="https://blog.example.test/wp-content/uploads/seo.jpg">
</head>
<body>
    <header><nav><a href="/menu">Menu Navigasi</a></nav></header>
    <main>
        <article class="post">
            <h1>Panduan Technical SEO WordPress</h1>
            <div class="entry-content">
                <p>Technical SEO membantu mesin pencari merayapi dan memahami struktur artikel perusahaan.</p>
                <h2>Struktur Heading</h2>
                <h3>Penggunaan H2 dan H3</h3>
                <img src="/uploads/diagram.png" alt="Diagram struktur heading" width="800" height="450">
                <img src="/uploads/spacer.png" alt="" role="presentation">
                <img src="/uploads/missing-alt.png">
                <a href="/artikel-terkait">Artikel Terkait</a>
                <a href="https://developers.google.com/search">Google Search Central</a>
                <a href="javascript:void(0)">Link Tidak Valid</a>
            </div>
        </article>
    </main>
    <footer><p>Copyright Footer</p></footer>
</body>
</html>
HTML;

        $parser = new HtmlDocumentParser(new DomainAllowlistService(new UrlNormalizer));
        $doc = $parser->parse($html, 'https://blog.example.test/panduan-technical-seo', 200);

        $this->assertSame('Panduan Technical SEO WordPress untuk Perusahaan', $doc->primaryTitle());
        $this->assertSame('Pelajari langkah pemeriksaan technical SEO untuk website WordPress perusahaan secara sistematis.', $doc->primaryMetaDescription());
        $this->assertSame('https://blog.example.test/panduan-technical-seo', $doc->primaryCanonical());
        $this->assertSame('Panduan Technical SEO WordPress', $doc->openGraph['title']);
        $this->assertFalse($doc->hasNoindexDirective());

        $this->assertSame(['Panduan Technical SEO WordPress'], $doc->h1);
        $this->assertSame(['Struktur Heading'], $doc->h2);
        $this->assertSame(['Penggunaan H2 dan H3'], $doc->h3);
        $this->assertSame('high', $doc->mainContentConfidence);
        $this->assertGreaterThan(5, $doc->wordCount);

        // Decorative image is distinguished from informative image missing alt (TC-011).
        $this->assertCount(3, $doc->images);
        $this->assertTrue($doc->images[0]['has_alt']);
        $this->assertSame(800, $doc->images[0]['width']);
        $this->assertTrue($doc->images[1]['is_decorative']);
        $this->assertFalse($doc->images[2]['has_alt']);
        $this->assertFalse($doc->images[2]['is_decorative']);

        // Internal vs external vs invalid syntax links.
        $this->assertCount(3, $doc->links);
        $this->assertTrue($doc->links[0]['is_internal']);
        $this->assertFalse($doc->links[1]['is_internal']);
        $this->assertTrue($doc->links[1]['is_valid_syntax']);
        $this->assertFalse($doc->links[2]['is_valid_syntax']);
    }

    public function test_detects_noindex_from_x_robots_tag_and_handles_low_confidence_fallback(): void
    {
        $html = '<html><body><div>Konten sederhana tanpa elemen article atau main.</div></body></html>';

        $parser = new HtmlDocumentParser(new DomainAllowlistService(new UrlNormalizer));
        $doc = $parser->parse(
            html: $html,
            finalUrl: 'https://blog.example.test/simple',
            httpStatus: 200,
            xRobotsTags: ['noindex, nofollow']
        );

        $this->assertTrue($doc->hasNoindexDirective());
        $this->assertSame('low', $doc->mainContentConfidence);
        $this->assertNull($doc->primaryTitle());
    }
}
