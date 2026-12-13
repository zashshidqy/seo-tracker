<?php

namespace Tests\Unit;

use App\Enums\CheckStatus;
use App\Models\Article;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Crawler\CrawlResult;
use App\Services\Seo\Parser\HtmlDocumentParser;
use App\Services\Seo\Rules\Content\ContentH1Rule;
use App\Services\Seo\Rules\Content\ContentHeadingHierarchyRule;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleRegistry;
use App\Services\Seo\Scoring\SeoScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeadingHierarchyDetectionTest extends TestCase
{
    use RefreshDatabase;

    private HtmlDocumentParser $parser;

    private ContentHeadingHierarchyRule $rule;

    private ContentH1Rule $h1Rule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parser = new HtmlDocumentParser(new DomainAllowlistService(new UrlNormalizer));
        $this->rule = new ContentHeadingHierarchyRule;
        $this->h1Rule = new ContentH1Rule;
    }

    private function evaluateHtml(string $html): array
    {
        $url = 'https://blog.example.test/uji-heading';
        $crawl = new CrawlResult(
            successful: true,
            httpStatus: 200,
            finalUrl: $url,
            contentType: 'text/html; charset=UTF-8',
            body: $html,
            redirectChain: [$url],
        );
        $doc = $this->parser->parseFromCrawlResult($crawl);
        $article = new Article([
            'url' => $url,
            'normalized_url' => $url,
        ]);
        $context = new RuleContext($article, $doc, $crawl);

        return [
            'doc' => $doc,
            'heading' => $this->rule->evaluate($context),
            'h1' => $this->h1Rule->evaluate($context),
            'context' => $context,
        ];
    }

    public function test_valid_heading_structures_pass_without_false_positives(): void
    {
        $cases = [
            'H1 -> H2 -> H3' => '<article class="entry-content"><h1>Judul Utama</h1><p>Isi.</p><h2>Bagian 1</h2><h3>Sub 1</h3></article>',
            'H1 -> H2 -> H3 -> H2' => '<article class="entry-content"><h1>Judul Utama</h1><p>Isi.</p><h2>Bagian 1</h2><h3>Sub 1</h3><h2>Bagian 2</h2></article>',
            'H2 -> H2' => '<article class="entry-content"><p>Isi.</p><h2>Bagian 1</h2><h2>Bagian 2</h2></article>',
            'H2 -> H3 -> H4' => '<article class="entry-content"><p>Isi.</p><h2>Bagian 1</h2><h3>Sub 1</h3><h4>Detail 1</h4></article>',
            'H4 -> H2 (naik kembali ke H2)' => '<article class="entry-content"><h1>Judul</h1><p>Isi.</p><h2>Bagian 1</h2><h3>Sub 1</h3><h4>Detail 1</h4><h2>Bagian 2</h2></article>',
        ];

        foreach ($cases as $label => $body) {
            $result = $this->evaluateHtml("<!doctype html><html><body>{$body}</body></html>");
            $eval = $result['heading'];

            $this->assertSame(CheckStatus::Pass, $eval->status, "Failed valid structure case: {$label}");
            $this->assertSame(5.0, $eval->scoreAwarded, "Unexpected scoreAwarded for {$label}");
            $this->assertSame(5.0, $eval->scorePossible, "Unexpected scorePossible for {$label}");
            $this->assertSame(0, $eval->details['level_skips'], "Expected 0 skips for {$label}");
            $this->assertNull($eval->issueTitle, "Expected no issue for {$label}");
            $this->assertSame(
                'Struktur heading artikel tersusun secara hierarkis dan tidak ditemukan loncatan level.',
                $eval->message
            );
        }
    }

    public function test_invalid_heading_level_skips_are_detected_with_accurate_details_and_scoring(): void
    {
        $cases = [
            'H1 -> H3' => [
                'html' => '<article class="entry-content"><h1>Judul Utama</h1><p>Isi.</p><h3>Langsung Sub H3</h3></article>',
                'from' => 1,
                'to' => 3,
                'missing' => 'H2',
            ],
            'H2 -> H4' => [
                'html' => '<article class="entry-content"><h1>Judul Utama</h1><p>Isi.</p><h2>Bagian Awal</h2><h4>Melompat ke H4</h4></article>',
                'from' => 2,
                'to' => 4,
                'missing' => 'H3',
            ],
            'H3 -> H5' => [
                'html' => '<article class="entry-content"><h1>Judul Utama</h1><p>Isi.</p><h2>Bagian</h2><h3>Sub</h3><h5>Melompat ke H5</h5></article>',
                'from' => 3,
                'to' => 5,
                'missing' => 'H4',
            ],
        ];

        foreach ($cases as $label => $spec) {
            $result = $this->evaluateHtml("<!doctype html><html><body>{$spec['html']}</body></html>");
            $eval = $result['heading'];

            $this->assertSame(CheckStatus::Warning, $eval->status, "Failed invalid case: {$label}");
            $this->assertSame(3.0, $eval->scoreAwarded, "Expected 3.0/5.0 for {$label}");
            $this->assertSame(5.0, $eval->scorePossible);
            $this->assertSame(1, $eval->details['level_skips']);
            $this->assertCount(1, $eval->details['skips']);
            $this->assertSame($spec['from'], $eval->details['skips'][0]['from_level']);
            $this->assertSame($spec['to'], $eval->details['skips'][0]['to_level']);
            $this->assertStringContainsString("Heading H{$spec['from']}", $eval->message);
            $this->assertStringContainsString("oleh H{$spec['to']}", $eval->message);
            $this->assertStringContainsString("Level {$spec['missing']} belum ditemukan", $eval->message);
            $this->assertSame('Urutan level heading melompat', $eval->issueTitle);
        }
    }

    public function test_ignores_headings_from_navigation_sidebar_related_posts_footer_widgets_and_modals(): void
    {
        $html = <<<'HTML'
<!doctype html>
<html lang="id">
<body>
  <header id="masthead" class="site-header">
    <h1>Logo Website di Global Header</h1>
    <nav class="main-navigation">
      <h5>Main Menu</h5>
      <h2>Search here...</h2>
    </nav>
  </header>

  <div class="breadcrumb"><h4>Home / Blog</h4></div>

  <main>
    <article class="post">
      <header class="entry-header">
        <h1>Panduan Lengkap Sistem Parkir Modern</h1>
      </header>
      <div class="entry-content">
        <p>Artikel ini membahas sistem parkir modern secara menyeluruh untuk gedung dan kawasan industri.</p>
        <h2>Manfaat Sistem Parkir Otomatis</h2>
        <h3>Efisiensi Akses Kendaraan</h3>
        <h3>Keamanan Area Parkir</h3>
        <h2>Tips Memilih Vendor Parkir</h2>

        <div class="related-posts">
          <h4>Artikel Terkait Lainnya</h4>
        </div>
        <div class="widget">
          <h5>Promo Widget Dalam Konten</h5>
        </div>
        <div class="modal">
          <div class="modal-header"><h2>Bagikan Artikel</h2></div>
        </div>
      </div>
      <footer class="entry-footer">
        <h5>Tag Artikel</h5>
      </footer>
    </article>

    <section class="comments-area">
      <h3>Tinggalkan Komentar</h3>
      <h6>Balasan Komentar</h6>
    </section>

    <aside class="sidebar widget-area">
      <h2>Recent Posts</h2>
      <h5>Widget Sidebar Skip</h5>
    </aside>
  </main>

  <footer class="site-footer footer-wrapper">
    <h3>Subscribe</h3>
    <h5>Useful Links</h5>
    <h4>Office Location</h4>
  </footer>
</body>
</html>
HTML;

        $result = $this->evaluateHtml($html);
        $doc = $result['doc'];
        $eval = $result['heading'];
        $h1Eval = $result['h1'];

        $this->assertTrue($doc->mainContentIdentified);
        $this->assertSame('.entry-content', $doc->mainContentSelector);
        $this->assertSame('outside_content', $doc->h1Context);
        $this->assertSame(['Panduan Lengkap Sistem Parkir Modern'], $doc->h1);
        $this->assertSame(['Manfaat Sistem Parkir Otomatis', 'Tips Memilih Vendor Parkir'], $doc->h2);
        $this->assertSame(['Efisiensi Akses Kendaraan', 'Keamanan Area Parkir'], $doc->h3);
        $this->assertCount(4, $doc->headingSequence);

        $this->assertSame(CheckStatus::Pass, $h1Eval->status);
        $this->assertSame(CheckStatus::Pass, $eval->status);
        $this->assertSame(0, $eval->details['level_skips']);
        $this->assertSame(5.0, $eval->scoreAwarded);
    }

    public function test_wordpress_h1_outside_entry_content_and_page_header_wrapper_class_context(): void
    {
        // Mirrors real WordPress theme pattern (including outer wrapper `page-header-hidden`)
        $validWpHtml = <<<'HTML'
<!doctype html>
<html lang="id">
<body>
  <div id="page" class="hfeed site page-header-hidden">
    <header id="masthead" class="site-header">
      <nav><h5>Main Menu</h5></nav>
    </header>
    <div class="page-header">
      <div class="pageheader-title">
        <h1>Vendor Parkir untuk Sistem Akses Modern</h1>
      </div>
    </div>
    <article id="post-15258" class="post">
      <div class="entry-content">
        <p>Paragraf pembuka artikel WordPress yang panjang dan informatif.</p>
        <h2>Mengenal Peran Vendor Parkir</h2>
        <h3>Penyediaan Barrier Gate</h3>
        <h2>FAQ Vendor Parkir</h2>
      </div>
    </article>
    <div class="footer-wrapper">
      <div class="footer-elementor"><h5>Useful Links</h5></div>
    </div>
  </div>
</body>
</html>
HTML;

        $validResult = $this->evaluateHtml($validWpHtml);
        $this->assertSame(['Vendor Parkir untuk Sistem Akses Modern'], $validResult['doc']->h1);
        $this->assertSame('outside_content', $validResult['doc']->h1Context);
        $this->assertSame(CheckStatus::Pass, $validResult['h1']->status);
        $this->assertSame(CheckStatus::Pass, $validResult['heading']->status);
        $this->assertSame(0, $validResult['heading']->details['level_skips']);

        // When H1 is outside .entry-content and content starts directly at H3 -> real H1 -> H3 skip MUST be caught
        $skipFromExternalH1Html = <<<'HTML'
<!doctype html>
<html>
<body>
  <div class="page-header">
    <h1>Judul Artikel WordPress</h1>
  </div>
  <article>
    <div class="entry-content">
      <p>Paragraf pembuka.</p>
      <h3>Langsung H3 Tanpa H2</h3>
    </div>
  </article>
</body>
</html>
HTML;

        $skipResult = $this->evaluateHtml($skipFromExternalH1Html);
        $this->assertSame(CheckStatus::Warning, $skipResult['heading']->status);
        $this->assertSame(1, $skipResult['heading']->details['level_skips']);
        $this->assertSame(1, $skipResult['heading']->details['skips'][0]['from_level']);
        $this->assertSame(3, $skipResult['heading']->details['skips'][0]['to_level']);

        // When no H1 exists in snippet and content starts at H2 -> H2 is valid starting subheading (no false positive)
        $noH1ValidH2Html = <<<'HTML'
<!doctype html>
<html>
<body>
  <div class="entry-content">
    <p>Paragraf pembuka tanpa H1 di potongan HTML.</p>
    <h2>Bagian Pertama</h2>
    <h3>Subbagian Pertama</h3>
    <h2>Bagian Kedua</h2>
  </div>
</body>
</html>
HTML;

        $noH1Result = $this->evaluateHtml($noH1ValidH2Html);
        $this->assertSame('unavailable', $noH1Result['doc']->h1Context);
        $this->assertSame(CheckStatus::Fail, $noH1Result['h1']->status);
        $this->assertSame(CheckStatus::Pass, $noH1Result['heading']->status);
        $this->assertSame(0, $noH1Result['heading']->details['level_skips']);
    }

    public function test_special_conditions_unidentified_content_hidden_empty_malformed_and_alt_selectors(): void
    {
        // 1. Main content not identified -> NOT silently analyzing full body; returns NotApplicable (no false penalty, not Pass)
        $unidentifiedHtml = '<html><body><nav><h5>Menu</h5></nav><div><h2>Teks Biasa</h2><h5>Footer Random</h5></div></body></html>';
        $unidentified = $this->evaluateHtml($unidentifiedHtml);

        $this->assertFalse($unidentified['doc']->mainContentIdentified);
        $this->assertSame([], $unidentified['doc']->headingSequence);
        $this->assertSame(CheckStatus::NotApplicable, $unidentified['heading']->status);
        $this->assertSame(0.0, $unidentified['heading']->scoreAwarded);
        $this->assertSame(0.0, $unidentified['heading']->scorePossible);
        $this->assertSame(
            'Analisis struktur heading tidak dapat diselesaikan karena konten utama artikel tidak berhasil diidentifikasi.',
            $unidentified['heading']->message
        );

        // Verify scoring keeps 100-point baseline and excludes NotApplicable from denominator
        $registry = new RuleRegistry;
        $this->assertSame(100.0, $registry->totalBaselineWeight());
        $score = (new SeoScoringService)->calculate([$unidentified['heading']]);
        $this->assertSame(0.0, $score['evaluated_weight']);
        $this->assertSame(0.0, $score['coverage_pct']);

        // 2. Empty headings, meaningless punctuation headings, and hidden headings are ignored
        $hiddenAndEmptyHtml = <<<'HTML'
<!doctype html>
<html>
<body>
  <div class="post-content">
    <h1>Judul Artikel</h1>
    <p>Isi artikel lengkap.</p>
    <h2>   </h2>
    <h3>---</h3>
    <h5 hidden>Hidden Attr Heading</h5>
    <h5 aria-hidden="true">Aria Hidden Heading</h5>
    <h5 style="display: none;">Display None Heading</h5>
    <h5 class="d-none">Bootstrap Hidden Heading</h5>
    <h5 class="screen-reader-text">Screen Reader Heading</h5>
    <h2>Subheading Sah</h2>
    <h3>Detail Sah</h3>
  </div>
</body>
</html>
HTML;
        $hiddenResult = $this->evaluateHtml($hiddenAndEmptyHtml);
        $this->assertSame('.post-content', $hiddenResult['doc']->mainContentSelector);
        $this->assertCount(3, $hiddenResult['doc']->headingSequence);
        $this->assertSame(CheckStatus::Pass, $hiddenResult['heading']->status);

        // 3. Article without any headings
        $noHeadingsHtml = '<html><body><article><p>'.str_repeat('Paragraf tanpa heading sama sekali. ', 20).'</p></article></body></html>';
        $noHeadings = $this->evaluateHtml($noHeadingsHtml);
        $this->assertSame(CheckStatus::Warning, $noHeadings['heading']->status);
        $this->assertSame('Subheading H2/H3 belum tersedia', $noHeadings['heading']->issueTitle);

        // 4. Incomplete / malformed HTML still parses cleanly without throwing
        $malformedHtml = '<div class="article-content"><h1>Judul Tidak Tertutup<p>Konten artikel<h2>Bagian Satu<h3>Sub Satu';
        $malformed = $this->evaluateHtml($malformedHtml);
        $this->assertSame('.article-content', $malformed['doc']->mainContentSelector);
        $this->assertSame(CheckStatus::Pass, $malformed['heading']->status);

        // 5. Alternative WordPress selector: [itemprop="articleBody"]
        $itempropHtml = '<html><body><div itemprop="articleBody"><h1>Judul</h1><p>Konten.</p><h2>Bagian</h2><h3>Sub</h3></div></body></html>';
        $itemprop = $this->evaluateHtml($itempropHtml);
        $this->assertSame('[itemprop="articleBody"]', $itemprop['doc']->mainContentSelector);
        $this->assertSame(CheckStatus::Pass, $itemprop['heading']->status);
    }
}
