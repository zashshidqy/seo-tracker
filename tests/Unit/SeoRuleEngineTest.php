<?php

namespace Tests\Unit;

use App\Enums\ArticleSource;
use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Models\Article;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Crawler\CrawlResult;
use App\Services\Seo\Parser\HtmlDocumentParser;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\RuleRegistry;
use App\Services\Seo\Rules\SeoRuleInterface;
use App\Services\Seo\Scoring\SeoScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SeoRuleEngineTest extends TestCase
{
    use RefreshDatabase;

    private function buildRichHtml(string $title = 'Panduan Technical SEO WordPress untuk Website Perusahaan', string $robots = 'index, follow'): string
    {
        $bodyParagraph = str_repeat('Panduan technical SEO WordPress membantu tim perusahaan menjaga kualitas halaman artikel dan struktur konten. ', 12);

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    {$title}
    <meta name="description" content="Pelajari panduan technical SEO WordPress secara terstruktur untuk memeriksa metadata, heading, gambar, canonical, dan tautan internal.">
    <meta name="robots" content="{$robots}">
    <link rel="canonical" href="https://blog.example.test/panduan-technical-seo-wordpress">
    <meta property="og:title" content="Panduan Technical SEO WordPress">
    <meta property="og:description" content="Ringkasan OG panduan technical SEO WordPress.">
    <meta property="og:image" content="https://blog.example.test/uploads/seo-cover.jpg">
</head>
<body>
    <main>
        <article class="entry-content">
            <h1>Panduan Technical SEO WordPress</h1>
            <p>{$bodyParagraph}</p>
            <h2>Struktur Heading</h2>
            <h3>Penggunaan H2 dan H3</h3>
            <img src="/uploads/diagram.png" alt="Diagram struktur SEO WordPress" width="800" height="450">
            <img src="/uploads/spacer.png" alt="" role="presentation" width="1" height="1">
            <a href="/artikel-terkait">Artikel Terkait</a>
        </article>
    </main>
</body>
</html>
HTML;
    }

    public function test_rule_registry_has_21_rules_with_exact_category_weights_summing_to_100(): void
    {
        $registry = new RuleRegistry;

        $this->assertCount(21, $registry->rules());
        $this->assertSame(100.0, $registry->totalBaselineWeight());

        foreach (CheckCategory::cases() as $category) {
            $sum = array_sum(array_map(
                static fn (SeoRuleInterface $rule): float => $rule->category() === $category ? $rule->weight() : 0.0,
                $registry->rules()
            ));
            $this->assertSame((float) $category->maxWeight(), $sum, "Weight mismatch for category {$category->value}");
        }
    }

    public function test_complete_article_with_focus_keyword_achieves_full_coverage_and_excellent_score(): void
    {
        $html = $this->buildRichHtml('<title>Panduan Technical SEO WordPress untuk Website Perusahaan</title>');
        $article = new Article([
            'url' => 'https://blog.example.test/panduan-technical-seo-wordpress',
            'normalized_url' => 'https://blog.example.test/panduan-technical-seo-wordpress',
            'focus_keyword' => 'technical seo wordpress',
            'source' => ArticleSource::Sitemap,
        ]);

        $parser = new HtmlDocumentParser(new DomainAllowlistService(new UrlNormalizer));
        $doc = $parser->parse($html, $article->normalized_url, 200);
        $crawl = new CrawlResult(successful: true, httpStatus: 200, finalUrl: $article->normalized_url, body: $html);

        $registry = new RuleRegistry;
        $evaluations = $registry->evaluateAll(new RuleContext($article, $doc, $crawl));
        $score = (new SeoScoringService)->calculate($evaluations);

        $this->assertSame(100.0, $score['coverage_pct']);
        $this->assertSame(100.0, $score['seo_score']);
        $this->assertFalse($score['is_provisional']);
        $this->assertSame('Excellent', $score['score_band']);
    }

    public function test_missing_title_and_noindex_fail_expected_rules_and_decorative_image_does_not_fail(): void
    {
        // TC-010 (missing title), TC-011 (decorative alt=""), TC-012 (robots noindex)
        $html = $this->buildRichHtml('', 'noindex, nofollow');
        $article = new Article([
            'url' => 'https://blog.example.test/panduan-technical-seo-wordpress',
            'normalized_url' => 'https://blog.example.test/panduan-technical-seo-wordpress',
            'focus_keyword' => 'technical seo wordpress',
            'source' => ArticleSource::Sitemap,
        ]);

        $parser = new HtmlDocumentParser(new DomainAllowlistService(new UrlNormalizer));
        $doc = $parser->parse($html, $article->normalized_url, 200);
        $crawl = new CrawlResult(successful: true, httpStatus: 200, finalUrl: $article->normalized_url, body: $html);

        $byKey = collect((new RuleRegistry)->evaluateAll(new RuleContext($article, $doc, $crawl)))->keyBy('checkKey');

        $this->assertSame(CheckStatus::Fail, $byKey['META_TITLE']->status);
        $this->assertSame(CheckStatus::Pass, $byKey['IMAGE_ALT']->status);
        $this->assertSame(CheckStatus::Fail, $byKey['TECH_ROBOTS']->status);
        $this->assertSame(CheckStatus::Fail, $byKey['TECH_INDEXABILITY']->status);
    }

    public function test_empty_focus_keyword_marks_keyword_rules_not_applicable_and_lowers_coverage(): void
    {
        // TC-015: Focus keyword empty -> N/A, not fail, coverage drops.
        $html = '<html><head><title>Judul Artikel Tanpa Gambar Sama Sekali</title></head><body><article><h1>Judul</h1><p>'.str_repeat('Konten teks artikel. ', 30).'</p></article></body></html>';
        $article = new Article([
            'url' => 'https://blog.example.test/tanpa-keyword',
            'normalized_url' => 'https://blog.example.test/tanpa-keyword',
            'focus_keyword' => null,
            'source' => ArticleSource::Manual,
        ]);

        $parser = new HtmlDocumentParser(new DomainAllowlistService(new UrlNormalizer));
        $doc = $parser->parse($html, $article->normalized_url, 200);
        $crawl = new CrawlResult(successful: true, httpStatus: 200, finalUrl: $article->normalized_url, body: $html);

        $evaluations = (new RuleRegistry)->evaluateAll(new RuleContext($article, $doc, $crawl));
        $byKey = collect($evaluations)->keyBy('checkKey');

        foreach (['KEYWORD_TITLE', 'KEYWORD_H1', 'KEYWORD_DESC', 'KEYWORD_BODY', 'KEYWORD_SLUG'] as $key) {
            $this->assertSame(CheckStatus::NotApplicable, $byKey[$key]->status);
        }

        $score = (new SeoScoringService)->calculate($evaluations);
        $this->assertLessThan(80.0, $score['coverage_pct']);
        $this->assertTrue($score['is_provisional']);
        $this->assertSame('Provisional / Parsial', $score['score_band']);
    }

    public function test_throwing_rule_is_recorded_as_error_not_fail_and_excluded_from_denominator(): void
    {
        // TC-016: Rule exception -> ERROR, not FAIL, lowers coverage.
        $crashingRule = new class implements SeoRuleInterface
        {
            public function key(): string
            {
                return 'CRASHING_RULE';
            }

            public function category(): CheckCategory
            {
                return CheckCategory::Metadata;
            }

            public function weight(): float
            {
                return 25.0;
            }

            public function evaluate(RuleContext $context): RuleEvaluation
            {
                throw new RuntimeException('Simulated parser failure');
            }
        };

        $registry = new RuleRegistry(null, [$crashingRule]);
        $article = new Article(['url' => 'https://blog.example.test/a', 'normalized_url' => 'https://blog.example.test/a']);
        $doc = (new HtmlDocumentParser(new DomainAllowlistService(new UrlNormalizer)))->parse('<html></html>', 'https://blog.example.test/a', 200);
        $crawl = new CrawlResult(successful: true, httpStatus: 200, finalUrl: 'https://blog.example.test/a', body: '<html></html>');

        $evaluations = $registry->evaluateAll(new RuleContext($article, $doc, $crawl));
        $score = (new SeoScoringService)->calculate($evaluations);

        $this->assertSame(CheckStatus::Error, $evaluations[0]->status);
        $this->assertTrue($score['has_errors']);
        $this->assertNull($score['seo_score']);
        $this->assertSame(0.0, $score['coverage_pct']);
        $this->assertSame('N/A', $score['score_band']);
    }
}
