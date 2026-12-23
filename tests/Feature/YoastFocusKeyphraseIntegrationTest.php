<?php

namespace Tests\Feature;

use App\Enums\ArticleSource;
use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\FocusKeywordSource;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\User;
use App\Services\Articles\FocusKeywordSyncService;
use App\Services\Seo\Crawler\CrawlResult;
use App\Services\Seo\Crawler\DnsResolverInterface;
use App\Services\Seo\Parser\HtmlDocumentParser;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleRegistry;
use App\Services\Seo\SeoAuditService;
use App\Services\Sitemap\SitemapImporter;
use App\Services\WordPress\YoastFocusKeyphraseResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class YoastFocusKeyphraseIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('seo.allowed_hosts', ['blog.example.test']);
        config()->set('seo.wordpress.yoast_focus_field', 'yoast_focuskw');
        config()->set('seo.wordpress.rest_username', '');
        config()->set('seo.wordpress.rest_app_password', '');

        $this->app->bind(DnsResolverInterface::class, static fn () => new class implements DnsResolverInterface
        {
            public function resolveAll(string $host): array
            {
                return strtolower($host) === 'blog.example.test' ? ['93.184.216.34'] : [];
            }
        });
    }

    public function test_yoast_focus_keyphrase_available_is_synced_on_sitemap_import_for_published_posts_only(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $sitemapXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>https://blog.example.test/instalasi-cctv-cikarang/</loc></url>
  <url><loc>https://blog.example.test/layanan-kami/</loc></url>
</urlset>
XML;

        Http::fake([
            'https://blog.example.test/wp-sitemap.xml' => Http::response($sitemapXml, 200, ['Content-Type' => 'application/xml']),
            'https://blog.example.test/wp-json/wp/v2/posts*' => Http::response([
                [
                    'id' => 101,
                    'type' => 'post',
                    'status' => 'publish',
                    'link' => 'https://blog.example.test/instalasi-cctv-cikarang/',
                    'slug' => 'instalasi-cctv-cikarang',
                    'title' => ['rendered' => 'Jasa Instalasi CCTV Cikarang'],
                    'yoast_focuskw' => 'jasa pasang cctv cikarang',
                    'yoast_head_json' => ['title' => 'Jasa Instalasi CCTV Cikarang'],
                ],
            ], 200),
            'https://blog.example.test/wp-json/wp/v2/pages*' => Http::response([
                [
                    'id' => 201,
                    'type' => 'page',
                    'status' => 'publish',
                    'link' => 'https://blog.example.test/layanan-kami/',
                    'slug' => 'layanan-kami',
                    'title' => ['rendered' => 'Layanan Kami'],
                    'meta' => ['_yoast_wpseo_focuskw' => 'jasa instalasi jaringan'],
                    'yoast_head_json' => ['title' => 'Layanan Kami'],
                ],
            ], 200),
        ]);

        $summary = app(SitemapImporter::class)->import('https://blog.example.test/wp-sitemap.xml', $staff);

        // Only published `post` is imported; WordPress `page` is skipped as unsupported.
        $this->assertSame(1, $summary['imported']);
        $this->assertSame(1, $summary['unsupported']);
        $this->assertSame(1, $summary['keywords_synced']);

        $post = Article::query()->where('normalized_url', 'https://blog.example.test/instalasi-cctv-cikarang')->firstOrFail();
        $this->assertSame('jasa pasang cctv cikarang', $post->focus_keyword);
        $this->assertSame(FocusKeywordSource::Yoast, $post->focus_keyword_source);
        $this->assertSame('jasa pasang cctv cikarang', $post->yoast_focus_keyword);
        $this->assertNull($post->manual_focus_keyword);
        $this->assertNotNull($post->focus_keyword_synced_at);

        $this->assertNull(Article::query()->where('normalized_url', 'https://blog.example.test/layanan-kami')->first());
    }

    public function test_unavailable_yoast_metadata_never_fabricates_keyword_from_tags_or_schema(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $sitemapXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>https://blog.example.test/artikel-tanpa-yoast-field/</loc></url>
</urlset>
XML;

        Http::fake([
            'https://blog.example.test/wp-sitemap.xml' => Http::response($sitemapXml, 200, ['Content-Type' => 'application/xml']),
            'https://blog.example.test/wp-json/wp/v2/posts*' => Http::response([
                [
                    'link' => 'https://blog.example.test/artikel-tanpa-yoast-field/',
                    'slug' => 'artikel-tanpa-yoast-field',
                    'title' => ['rendered' => 'Artikel Publik Yoast Standar'],
                    'meta' => ['footnotes' => ''],
                    'yoast_head_json' => [
                        'title' => 'Artikel Publik Yoast Standar',
                        'schema' => [
                            '@graph' => [
                                ['keywords' => ['BrandTag', 'CCTV Umum']],
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://blog.example.test/wp-json/wp/v2/pages*' => Http::response([], 200),
        ]);

        app(SitemapImporter::class)->import('https://blog.example.test/wp-sitemap.xml', $staff);

        $article = Article::query()->where('normalized_url', 'https://blog.example.test/artikel-tanpa-yoast-field')->firstOrFail();
        $this->assertNull($article->focus_keyword);
        $this->assertSame(FocusKeywordSource::None, $article->focus_keyword_source);
        $this->assertNull($article->yoast_focus_keyword);
        $this->assertFalse($article->hasFocusKeyword());
    }

    public function test_manual_fallback_is_preserved_when_reimporting_with_empty_or_unavailable_yoast(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $article = Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Panduan Keamanan Jaringan',
            'url' => 'https://blog.example.test/keamanan-jaringan/',
            'normalized_url' => 'https://blog.example.test/keamanan-jaringan',
            'focus_keyword' => 'keamanan jaringan perusahaan',
            'focus_keyword_source' => FocusKeywordSource::Manual,
            'manual_focus_keyword' => 'keamanan jaringan perusahaan',
            'source' => ArticleSource::Sitemap,
        ]);

        $sitemapXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>https://blog.example.test/keamanan-jaringan/</loc></url>
</urlset>
XML;

        // Re-import when Yoast exposes an empty focus keyphrase string
        Http::fake([
            'https://blog.example.test/wp-sitemap.xml' => Http::response($sitemapXml, 200, ['Content-Type' => 'application/xml']),
            'https://blog.example.test/wp-json/wp/v2/posts*' => Http::response([
                [
                    'link' => 'https://blog.example.test/keamanan-jaringan/',
                    'slug' => 'keamanan-jaringan',
                    'title' => ['rendered' => 'Panduan Keamanan Jaringan'],
                    'yoast_focuskw' => '',
                ],
            ], 200),
            'https://blog.example.test/wp-json/wp/v2/pages*' => Http::response([], 200),
        ]);

        $summary = app(SitemapImporter::class)->import('https://blog.example.test/wp-sitemap.xml', $staff);

        $this->assertSame(0, $summary['imported']);
        $this->assertSame(1, $summary['skipped_duplicate']);
        $this->assertSame(1, Article::count());

        $article->refresh();
        $this->assertSame('keamanan jaringan perusahaan', $article->focus_keyword);
        $this->assertSame(FocusKeywordSource::Manual, $article->focus_keyword_source);
        $this->assertSame('keamanan jaringan perusahaan', $article->manual_focus_keyword);
        $this->assertNull($article->yoast_focus_keyword);
    }

    public function test_conflict_between_manual_and_yoast_prioritizes_yoast_and_falls_back_cleanly(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $article = Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Tips Pemasangan CCTV Pabrik',
            'url' => 'https://blog.example.test/cctv-pabrik/',
            'normalized_url' => 'https://blog.example.test/cctv-pabrik',
            'focus_keyword' => 'pasang cctv manual',
            'focus_keyword_source' => FocusKeywordSource::Manual,
            'manual_focus_keyword' => 'pasang cctv manual',
        ]);

        // 1. Yoast becomes available -> Yoast takes priority, manual fallback preserved, conflict flagged explicitly
        // 3. On second sync, Yoast keyphrase is cleared -> automatically falls back to manual
        Http::fake([
            'https://blog.example.test/wp-json/wp/v2/posts*' => Http::sequence()
                ->push([
                    [
                        'link' => 'https://blog.example.test/cctv-pabrik/',
                        'slug' => 'cctv-pabrik',
                        'yoast_focuskw' => 'jasa cctv pabrik',
                    ],
                ], 200)
                ->push([
                    [
                        'link' => 'https://blog.example.test/cctv-pabrik/',
                        'slug' => 'cctv-pabrik',
                        'yoast_focuskw' => '',
                    ],
                ], 200),
            'https://blog.example.test/wp-json/wp/v2/pages*' => Http::response([], 200),
        ]);

        $this->actingAs($staff)
            ->post(route('articles.sync-yoast-keyword', $article))
            ->assertRedirect(route('articles.show', $article))
            ->assertSessionHas('status');

        $article->refresh();
        $this->assertSame('jasa cctv pabrik', $article->focus_keyword);
        $this->assertSame(FocusKeywordSource::Yoast, $article->focus_keyword_source);
        $this->assertSame('jasa cctv pabrik', $article->yoast_focus_keyword);
        $this->assertSame('pasang cctv manual', $article->manual_focus_keyword);
        $this->assertTrue($article->hasKeywordConflict());

        // Detail UI shows active keyword, source, conflict explanation, and manual form
        $this->actingAs($staff)
            ->get(route('articles.show', $article))
            ->assertOk()
            ->assertSee('jasa cctv pabrik')
            ->assertSee('pasang cctv manual')
            ->assertSee('Yoast SEO')
            ->assertSee('Prioritas Sumber Keyword');

        // 2. Updating manual keyword via UI form stores fallback while Yoast remains primary
        $this->actingAs($staff)
            ->patch(route('articles.focus-keyword.update', $article), [
                'focus_keyword' => 'cctv industri manual',
            ])
            ->assertRedirect(route('articles.show', $article));

        $article->refresh();
        $this->assertSame('jasa cctv pabrik', $article->focus_keyword);
        $this->assertSame(FocusKeywordSource::Yoast, $article->focus_keyword_source);
        $this->assertSame('cctv industri manual', $article->manual_focus_keyword);

        // 3. Re-import/sync when Yoast keyphrase is later cleared -> automatically falls back to manual
        $this->actingAs($staff)
            ->post(route('articles.sync-yoast-keyword', $article))
            ->assertRedirect(route('articles.show', $article));

        $article->refresh();
        $this->assertSame('cctv industri manual', $article->focus_keyword);
        $this->assertSame(FocusKeywordSource::Manual, $article->focus_keyword_source);
        $this->assertNull($article->yoast_focus_keyword);
        $this->assertFalse($article->hasKeywordConflict());
    }

    public function test_reimport_updates_changed_yoast_keyphrase_without_duplicating_article(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $article = Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Artikel CCTV',
            'url' => 'https://blog.example.test/artikel-cctv/',
            'normalized_url' => 'https://blog.example.test/artikel-cctv',
            'focus_keyword' => 'keyword yoast lama',
            'focus_keyword_source' => FocusKeywordSource::Yoast,
            'yoast_focus_keyword' => 'keyword yoast lama',
            'source' => ArticleSource::Sitemap,
        ]);

        $sitemapXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>https://blog.example.test/artikel-cctv/</loc></url>
</urlset>
XML;

        Http::fake([
            'https://blog.example.test/wp-sitemap.xml' => Http::response($sitemapXml, 200, ['Content-Type' => 'application/xml']),
            'https://blog.example.test/wp-json/wp/v2/posts*' => Http::response([
                [
                    'link' => 'https://blog.example.test/artikel-cctv/',
                    'slug' => 'artikel-cctv',
                    'title' => ['rendered' => 'Artikel CCTV'],
                    'yoast_focuskw' => 'keyword yoast baru',
                ],
            ], 200),
            'https://blog.example.test/wp-json/wp/v2/pages*' => Http::response([], 200),
        ]);

        $summary = app(SitemapImporter::class)->import('https://blog.example.test/wp-sitemap.xml', $staff);

        $this->assertSame(0, $summary['imported']);
        $this->assertSame(1, $summary['skipped_duplicate']);
        $this->assertSame(1, $summary['keywords_synced']);
        $this->assertSame(1, Article::count());

        $article->refresh();
        $this->assertSame('keyword yoast baru', $article->focus_keyword);
        $this->assertSame('keyword yoast baru', $article->yoast_focus_keyword);
        $this->assertSame(FocusKeywordSource::Yoast, $article->focus_keyword_source);
    }

    public function test_seo_checker_uses_exact_phrase_matching_without_substring_false_positives_and_checks_subheadings_and_image_alt(): void
    {
        $parser = app(HtmlDocumentParser::class);
        $registry = new RuleRegistry;

        // 1. Substring false-positive test: keyword "seo" must NOT match "paseo" or "video-paseo"
        $falsePositiveHtml = <<<'HTML'
<!doctype html>
<html lang="id">
<head>
  <title>Panduan Paseo Tisu Harian Terbaik</title>
  <meta name="description" content="Ulasan tisu paseo lembut untuk kebutuhan rumah tangga sehari-hari.">
</head>
<body>
  <article>
    <h1>Keunggulan Paseo untuk Keluarga</h1>
    <h2>Kenapa Memilih Paseo?</h2>
    <p>Produk paseo tersedia luas di toko terdekat dengan harga terjangkau.</p>
    <img src="/paseo.jpg" alt="Kemasan tisu paseo" width="800" height="400">
  </article>
</body>
</html>
HTML;

        $fpArticle = new Article([
            'url' => 'https://blog.example.test/ulasan-paseo-terbaik',
            'normalized_url' => 'https://blog.example.test/ulasan-paseo-terbaik',
            'focus_keyword' => 'seo',
        ]);
        $fpCrawl = new CrawlResult(
            successful: true,
            httpStatus: 200,
            finalUrl: $fpArticle->url,
            contentType: 'text/html',
            body: $falsePositiveHtml,
            redirectChain: [$fpArticle->url],
        );
        $fpDoc = $parser->parseFromCrawlResult($fpCrawl);
        $fpResults = collect($registry->evaluateAll(new RuleContext($fpArticle, $fpDoc, $fpCrawl)))->keyBy('checkKey');

        $this->assertSame(CheckStatus::Warning, $fpResults['KEYWORD_TITLE']->status);
        $this->assertSame(CheckStatus::Warning, $fpResults['KEYWORD_DESC']->status);
        $this->assertSame(CheckStatus::Warning, $fpResults['KEYWORD_SLUG']->status);
        $this->assertSame(CheckStatus::Warning, $fpResults['KEYWORD_H1']->status);
        $this->assertSame(CheckStatus::Fail, $fpResults['KEYWORD_BODY']->status);
        $this->assertFalse($fpResults['KEYWORD_BODY']->details['subheading_matched']);
        $this->assertFalse($fpResults['KEYWORD_BODY']->details['image_alt_matched']);

        // 2. Exact phrase match across Title, Meta Description, Slug, H1, Subheading (H2/H3), Body Content, and Image Alt
        $exactHtml = <<<'HTML'
<!doctype html>
<html lang="id">
<head>
  <title>Jasa Pasang CCTV Cikarang Profesional untuk Pabrik</title>
  <meta name="description" content="Layanan jasa pasang cctv cikarang bergaransi resmi dengan teknisi berpengalaman untuk pabrik dan gudang.">
</head>
<body>
  <article>
    <h1>Layanan Jasa Pasang CCTV Cikarang</h1>
    <h2>Keunggulan Jasa Pasang CCTV Cikarang Kami</h2>
    <p>Kami menyediakan jasa pasang cctv cikarang dengan kamera resolusi tinggi dan pemantauan jarak jauh.</p>
    <img src="/cctv.jpg" alt="Teknisi jasa pasang cctv cikarang sedang instalasi kamera" width="800" height="450">
  </article>
</body>
</html>
HTML;

        $exactArticle = new Article([
            'url' => 'https://blog.example.test/jasa-pasang-cctv-cikarang',
            'normalized_url' => 'https://blog.example.test/jasa-pasang-cctv-cikarang',
            'focus_keyword' => 'jasa pasang cctv cikarang',
        ]);
        $exactCrawl = new CrawlResult(
            successful: true,
            httpStatus: 200,
            finalUrl: $exactArticle->url,
            contentType: 'text/html',
            body: $exactHtml,
            redirectChain: [$exactArticle->url],
        );
        $exactDoc = $parser->parseFromCrawlResult($exactCrawl);
        $exactResults = collect($registry->evaluateAll(new RuleContext($exactArticle, $exactDoc, $exactCrawl)))->keyBy('checkKey');

        $this->assertSame(CheckStatus::Pass, $exactResults['KEYWORD_TITLE']->status);
        $this->assertSame(CheckStatus::Pass, $exactResults['KEYWORD_DESC']->status);
        $this->assertSame(CheckStatus::Pass, $exactResults['KEYWORD_SLUG']->status);
        $this->assertSame(CheckStatus::Pass, $exactResults['KEYWORD_H1']->status);
        $this->assertSame(CheckStatus::Pass, $exactResults['KEYWORD_BODY']->status);
        $this->assertTrue($exactResults['KEYWORD_BODY']->details['subheading_matched']);
        $this->assertTrue($exactResults['KEYWORD_BODY']->details['image_alt_matched']);
        $this->assertSame(100.0, $registry->totalBaselineWeight());
    }

    public function test_empty_focus_keyword_skips_keyword_scoring_and_renders_guidance_on_audit_show(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $article = Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Artikel Tanpa Keyword',
            'url' => 'https://blog.example.test/artikel-tanpa-keyword',
            'normalized_url' => 'https://blog.example.test/artikel-tanpa-keyword',
            'focus_keyword' => null,
            'focus_keyword_source' => FocusKeywordSource::None,
        ]);

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://blog.example.test/artikel-tanpa-keyword' => Http::response(
                '<!doctype html><html><head><title>Artikel Tanpa Keyword yang Cukup Panjang untuk Uji SEO</title><meta name="description" content="Meta description yang memadai untuk kebutuhan pengujian audit SEO artikel tanpa focus keyword."></head><body><article><h1>Artikel Tanpa Keyword</h1><p>'.str_repeat('Konten artikel lengkap. ', 30).'</p></article></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
        ]);

        $audit = app(SeoAuditService::class)->requestAudit($article, $staff, runSync: true);
        $keywordChecks = $audit->checks()->where('category', CheckCategory::Keyword->value)->get();

        $this->assertCount(5, $keywordChecks);
        $this->assertTrue($keywordChecks->every(fn ($c) => $c->status === CheckStatus::NotApplicable));

        $this->actingAs($staff)
            ->get(route('audits.show', $audit))
            ->assertOk()
            ->assertSee('Focus Keyword Belum Ditentukan')
            ->assertSee('Yoast SEO');
    }

    public function test_legacy_articles_with_only_focus_keyword_remain_compatible(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        // Simulate legacy creation where only `focus_keyword` is provided without source/manual columns
        $legacy = Article::query()->create([
            'created_by' => $staff->id,
            'title' => 'Artikel Lama',
            'url' => 'https://blog.example.test/artikel-lama',
            'normalized_url' => 'https://blog.example.test/artikel-lama',
            'normalized_url_hash' => Article::hashNormalizedUrl('https://blog.example.test/artikel-lama'),
            'focus_keyword' => 'keyword artikel lama',
            'source' => ArticleSource::Manual,
            'is_active' => true,
        ]);

        $legacy->refresh();
        $this->assertSame('keyword artikel lama', $legacy->focus_keyword);
        $this->assertSame(FocusKeywordSource::Manual, $legacy->focus_keyword_source);
        $this->assertSame('keyword artikel lama', $legacy->manual_focus_keyword);

        $this->actingAs($staff)
            ->get(route('articles.show', $legacy))
            ->assertOk()
            ->assertSee('keyword artikel lama')
            ->assertSee('Manual');
    }

    public function test_authenticated_bulk_and_slug_requests_include_edit_context_basic_auth_and_no_cache_header(): void
    {
        config()->set('seo.wordpress.rest_username', 'wp-reader');
        config()->set('seo.wordpress.rest_app_password', 'abcd efgh ijkl mnop');

        Http::fake([
            'https://blog.example.test/wp-json/wp/v2/posts*' => Http::response([
                [
                    'link' => 'https://blog.example.test/kunci-kartu-keamanan/',
                    'slug' => 'kunci-kartu-keamanan',
                    'yoast_focuskw' => 'Kunci Kartu',
                ],
            ], 200),
            'https://blog.example.test/wp-json/wp/v2/pages*' => Http::response([], 200),
        ]);

        $resolver = app(YoastFocusKeyphraseResolver::class);

        // 1. Bulk endpoint
        $map = $resolver->fetchFocusKeyphraseMap('https://blog.example.test/kunci-kartu-keamanan/');
        $resolvedBulk = $resolver->resolveForUrl('https://blog.example.test/kunci-kartu-keamanan/', $map);
        $this->assertSame(YoastFocusKeyphraseResolver::STATUS_FOUND, $resolvedBulk['status']);
        $this->assertSame('Kunci Kartu', $resolvedBulk['keyword']);

        // 2. Slug fallback endpoint (empty prefetched map)
        $resolvedSlug = $resolver->resolveForUrl('https://blog.example.test/kunci-kartu-keamanan/', []);
        $this->assertSame(YoastFocusKeyphraseResolver::STATUS_FOUND, $resolvedSlug['status']);
        $this->assertSame('Kunci Kartu', $resolvedSlug['keyword']);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return str_contains($request->url(), '/wp-json/wp/v2/posts?per_page=100&page=1&status=publish&context=edit&_fields=')
                && $request->hasHeader('Authorization')
                && str_starts_with((string) $request->header('Authorization')[0], 'Basic ')
                && $request->hasHeader('Cache-Control', 'no-cache');
        });

        Http::assertSent(function (HttpClientRequest $request): bool {
            return str_contains($request->url(), '/wp-json/wp/v2/posts?slug=kunci-kartu-keamanan&status=publish&context=edit&_fields=')
                && $request->hasHeader('Authorization')
                && str_starts_with((string) $request->header('Authorization')[0], 'Basic ')
                && $request->hasHeader('Cache-Control', 'no-cache');
        });
    }

    public function test_unauthenticated_and_partial_credential_requests_omit_edit_context_auth_and_no_cache_header(): void
    {
        $credentialCases = [
            ['', ''],
            ['wp-reader-only', ''],
            ['', 'app-pass-only'],
        ];

        foreach ($credentialCases as [$username, $appPassword]) {
            config()->set('seo.wordpress.rest_username', $username);
            config()->set('seo.wordpress.rest_app_password', $appPassword);

            Http::fake([
                'https://blog.example.test/wp-json/wp/v2/posts*' => Http::response([
                    [
                        'link' => 'https://blog.example.test/publik-tanpa-auth/',
                        'slug' => 'publik-tanpa-auth',
                        'yoast_focuskw' => null,
                    ],
                ], 200),
                'https://blog.example.test/wp-json/wp/v2/pages*' => Http::response([], 200),
            ]);

            $resolver = app(YoastFocusKeyphraseResolver::class);
            $map = $resolver->fetchFocusKeyphraseMap('https://blog.example.test/publik-tanpa-auth/');
            $bulkResult = $resolver->resolveForUrl('https://blog.example.test/publik-tanpa-auth/', $map);
            $slugResult = $resolver->resolveForUrl('https://blog.example.test/publik-tanpa-auth/', []);

            $this->assertSame(YoastFocusKeyphraseResolver::STATUS_UNAVAILABLE, $bulkResult['status']);
            $this->assertNull($bulkResult['keyword']);
            $this->assertSame(YoastFocusKeyphraseResolver::STATUS_UNAVAILABLE, $slugResult['status']);
            $this->assertNull($slugResult['keyword']);

            Http::assertSent(function (HttpClientRequest $request): bool {
                return str_contains($request->url(), '/wp-json/wp/v2/posts?')
                    && ! str_contains($request->url(), 'context=edit')
                    && ! $request->hasHeader('Authorization')
                    && ! $request->hasHeader('Cache-Control');
            });
        }
    }

    public function test_resolver_distinguishes_available_empty_and_null_yoast_metadata_states(): void
    {
        config()->set('seo.wordpress.rest_username', 'wp-reader');
        config()->set('seo.wordpress.rest_app_password', 'abcd efgh ijkl mnop');

        Http::fake([
            'https://blog.example.test/wp-json/wp/v2/posts*' => Http::response([
                [
                    'link' => 'https://blog.example.test/artikel-tersedia/',
                    'slug' => 'artikel-tersedia',
                    'yoast_focuskw' => 'Digital Lock',
                ],
                [
                    'link' => 'https://blog.example.test/artikel-kosong/',
                    'slug' => 'artikel-kosong',
                    'yoast_focuskw' => '   ',
                ],
                [
                    'link' => 'https://blog.example.test/artikel-null/',
                    'slug' => 'artikel-null',
                    'yoast_focuskw' => null,
                ],
            ], 200),
            'https://blog.example.test/wp-json/wp/v2/pages*' => Http::response([], 200),
        ]);

        $resolver = app(YoastFocusKeyphraseResolver::class);
        $map = $resolver->fetchFocusKeyphraseMap('https://blog.example.test/artikel-tersedia/');

        $found = $resolver->resolveForUrl('https://blog.example.test/artikel-tersedia/', $map);
        $this->assertSame(YoastFocusKeyphraseResolver::STATUS_FOUND, $found['status']);
        $this->assertSame('Digital Lock', $found['keyword']);

        $empty = $resolver->resolveForUrl('https://blog.example.test/artikel-kosong/', $map);
        $this->assertSame(YoastFocusKeyphraseResolver::STATUS_EMPTY, $empty['status']);
        $this->assertNull($empty['keyword']);

        $unavailable = $resolver->resolveForUrl('https://blog.example.test/artikel-null/', $map);
        $this->assertSame(YoastFocusKeyphraseResolver::STATUS_UNAVAILABLE, $unavailable['status']);
        $this->assertNull($unavailable['keyword']);
    }

    public function test_authenticated_sync_bypasses_stale_cached_public_null_response_with_edit_context(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $article = Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Digital Lock untuk Kontrol Akses Pintu Modern',
            'url' => 'https://blog.example.test/digital-lock-modern/',
            'normalized_url' => 'https://blog.example.test/digital-lock-modern',
            'focus_keyword' => null,
            'focus_keyword_source' => FocusKeywordSource::None,
        ]);

        config()->set('seo.wordpress.rest_username', 'wp-reader');
        config()->set('seo.wordpress.rest_app_password', 'abcd efgh ijkl mnop');

        // Simulate WordPress origin cache returning stale cached public null on non-context=edit URLs
        // while returning live Yoast focus keyphrase only when context=edit + Basic Auth + Cache-Control: no-cache are sent.
        Http::fake(function (HttpClientRequest $request) {
            $url = $request->url();

            if (str_contains($url, '/wp-json/wp/v2/pages')) {
                return Http::response([], 200);
            }

            if (
                str_contains($url, 'context=edit')
                && $request->hasHeader('Authorization')
                && $request->hasHeader('Cache-Control', 'no-cache')
            ) {
                return Http::response([
                    [
                        'link' => 'https://blog.example.test/digital-lock-modern/',
                        'slug' => 'digital-lock-modern',
                        'yoast_focuskw' => 'Digital Lock',
                    ],
                ], 200, ['Cache-Control' => 'no-cache, must-revalidate, max-age=0, no-store, private']);
            }

            return Http::response([
                [
                    'link' => 'https://blog.example.test/digital-lock-modern/',
                    'slug' => 'digital-lock-modern',
                    'yoast_focuskw' => null,
                ],
            ], 200, ['Cache-Control' => 'max-age=31536000']);
        });

        $summary = app(FocusKeywordSyncService::class)->syncBatch($staff, limit: 10);

        $this->assertSame(1, $summary['scanned']);
        $this->assertSame(1, $summary['synced_yoast']);
        $this->assertSame(0, $summary['unavailable']);

        $article->refresh();
        $this->assertSame('Digital Lock', $article->focus_keyword);
        $this->assertSame('Digital Lock', $article->yoast_focus_keyword);
        $this->assertSame(FocusKeywordSource::Yoast, $article->focus_keyword_source);
    }

    public function test_unavailable_status_preserves_existing_yoast_focus_keyphrase_on_older_article_while_syncing_new_article(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $olderArticle = Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Artikel Lama Sudah Memiliki Yoast Keyword',
            'url' => 'https://blog.example.test/artikel-lama-yoast/',
            'normalized_url' => 'https://blog.example.test/artikel-lama-yoast',
            'focus_keyword' => 'keamanan akses kantor',
            'focus_keyword_source' => FocusKeywordSource::Yoast,
            'yoast_focus_keyword' => 'keamanan akses kantor',
            'focus_keyword_synced_at' => now()->subDays(7),
        ]);

        $newArticle = Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Artikel Baru Belum Tersinkronisasi',
            'url' => 'https://blog.example.test/artikel-baru-belum-sync/',
            'normalized_url' => 'https://blog.example.test/artikel-baru-belum-sync',
            'focus_keyword' => null,
            'focus_keyword_source' => FocusKeywordSource::None,
            'yoast_focus_keyword' => null,
            'focus_keyword_synced_at' => null,
        ]);

        config()->set('seo.wordpress.rest_username', 'wp-reader');
        config()->set('seo.wordpress.rest_app_password', 'abcd efgh ijkl mnop');

        Http::fake([
            'https://blog.example.test/wp-json/wp/v2/posts*' => Http::response([
                [
                    'link' => 'https://blog.example.test/artikel-lama-yoast/',
                    'slug' => 'artikel-lama-yoast',
                    'yoast_focuskw' => null,
                ],
                [
                    'link' => 'https://blog.example.test/artikel-baru-belum-sync/',
                    'slug' => 'artikel-baru-belum-sync',
                    'yoast_focuskw' => 'sistem absensi biometrik',
                ],
            ], 200),
            'https://blog.example.test/wp-json/wp/v2/pages*' => Http::response([], 200),
        ]);

        $summary = app(FocusKeywordSyncService::class)->syncBatch($staff, limit: 20);

        $this->assertSame(2, $summary['scanned']);
        $this->assertSame(1, $summary['synced_yoast']);
        $this->assertSame(1, $summary['unavailable']);
        $this->assertSame(0, $summary['empty']);

        // Older article MUST retain its previously stored Yoast focus keyphrase when STATUS_UNAVAILABLE occurs.
        $olderArticle->refresh();
        $this->assertSame('keamanan akses kantor', $olderArticle->focus_keyword);
        $this->assertSame('keamanan akses kantor', $olderArticle->yoast_focus_keyword);
        $this->assertSame(FocusKeywordSource::Yoast, $olderArticle->focus_keyword_source);

        // Newly published article receives its Yoast focus keyphrase.
        $newArticle->refresh();
        $this->assertSame('sistem absensi biometrik', $newArticle->focus_keyword);
        $this->assertSame('sistem absensi biometrik', $newArticle->yoast_focus_keyword);
        $this->assertSame(FocusKeywordSource::Yoast, $newArticle->focus_keyword_source);
        $this->assertNotNull($newArticle->focus_keyword_synced_at);

        // Ensure minimal _fields projection is preserved (never fetching heavy content/excerpt blobs).
        Http::assertSent(function (HttpClientRequest $request): bool {
            return str_contains($request->url(), '_fields=link,slug,meta,yoast_meta,yoast_head_json,yoast_focuskw')
                && ! str_contains($request->url(), 'content')
                && ! str_contains($request->url(), 'excerpt');
        });
    }

    public function test_authenticated_sync_handles_published_posts_with_and_without_focus_keyphrase_and_excludes_non_post_records(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $postWithKeyword = Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Layanan Integrasi Security System',
            'url' => 'https://blog.example.test/layanan-security-system/',
            'normalized_url' => 'https://blog.example.test/layanan-security-system',
            'wp_post_type' => 'post',
            'wp_post_status' => 'publish',
            'focus_keyword' => null,
            'focus_keyword_source' => FocusKeywordSource::None,
        ]);

        $postWithoutKeyword = Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Tips Keamanan Kantor Modern',
            'url' => 'https://blog.example.test/tips-keamanan-kantor/',
            'normalized_url' => 'https://blog.example.test/tips-keamanan-kantor',
            'wp_post_type' => 'post',
            'wp_post_status' => 'publish',
            'focus_keyword' => null,
            'focus_keyword_source' => FocusKeywordSource::None,
        ]);

        // Historical non-post record MUST NOT be counted in Yoast sync batch
        Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Produk CCTV Lama',
            'url' => 'https://blog.example.test/product/cctv-lama/',
            'normalized_url' => 'https://blog.example.test/product/cctv-lama',
            'wp_post_type' => 'product',
            'wp_post_status' => 'publish',
            'is_active' => false,
            'focus_keyword' => null,
            'focus_keyword_source' => FocusKeywordSource::None,
        ]);

        config()->set('seo.wordpress.rest_username', 'wp-reader');
        config()->set('seo.wordpress.rest_app_password', 'abcd efgh ijkl mnop');

        Http::fake([
            'https://blog.example.test/wp-json/wp/v2/posts*' => Http::response([
                [
                    'link' => 'https://blog.example.test/layanan-security-system/',
                    'slug' => 'layanan-security-system',
                    'yoast_focuskw' => 'jasa security system perusahaan',
                ],
                [
                    'link' => 'https://blog.example.test/tips-keamanan-kantor/',
                    'slug' => 'tips-keamanan-kantor',
                    'yoast_focuskw' => '',
                ],
            ], 200),
        ]);

        $summary = app(FocusKeywordSyncService::class)->syncBatch($staff, limit: 20);

        $this->assertSame(2, $summary['scanned']);
        $this->assertSame(1, $summary['synced_yoast']);
        $this->assertSame(1, $summary['empty']);
        $this->assertSame(0, $summary['unavailable']);

        $postWithKeyword->refresh();
        $this->assertSame('jasa security system perusahaan', $postWithKeyword->focus_keyword);
        $this->assertSame(FocusKeywordSource::Yoast, $postWithKeyword->focus_keyword_source);
        $this->assertNotNull($postWithKeyword->focus_keyword_synced_at);

        $postWithoutKeyword->refresh();
        $this->assertNull($postWithoutKeyword->focus_keyword);
        $this->assertNull($postWithoutKeyword->yoast_focus_keyword);
        $this->assertSame(FocusKeywordSource::None, $postWithoutKeyword->focus_keyword_source);
        $this->assertNotNull($postWithoutKeyword->focus_keyword_synced_at);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return str_contains($request->url(), '/wp-json/wp/v2/posts?per_page=100&page=1&status=publish&context=edit&_fields=')
                && $request->hasHeader('Authorization')
                && $request->hasHeader('Cache-Control', 'no-cache');
        });
        Http::assertNotSent(fn (HttpClientRequest $request): bool => str_contains($request->url(), '/wp-json/wp/v2/pages'));
    }

    public function test_out_of_scope_post_type_is_classified_unavailable_without_errors_or_wiping_existing_keyword(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $productNoKeyword = Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Produk Kamera CCTV Outdoor',
            'url' => 'https://blog.example.test/product/kamera-cctv-outdoor/',
            'normalized_url' => 'https://blog.example.test/product/kamera-cctv-outdoor',
            'focus_keyword' => null,
            'focus_keyword_source' => FocusKeywordSource::None,
        ]);

        $productWithManualKeyword = Article::factory()->create([
            'created_by' => $staff->id,
            'title' => 'Produk Mesin Absensi Wajah',
            'url' => 'https://blog.example.test/product/mesin-absensi-wajah/',
            'normalized_url' => 'https://blog.example.test/product/mesin-absensi-wajah',
            'focus_keyword' => 'mesin absensi wajah',
            'focus_keyword_source' => FocusKeywordSource::Manual,
            'manual_focus_keyword' => 'mesin absensi wajah',
        ]);

        config()->set('seo.wordpress.rest_username', 'wp-reader');
        config()->set('seo.wordpress.rest_app_password', 'abcd efgh ijkl mnop');

        // WordPress posts and pages endpoints do not include custom post types such as `product`.
        Http::fake([
            'https://blog.example.test/wp-json/wp/v2/posts*' => Http::response([], 200),
            'https://blog.example.test/wp-json/wp/v2/pages*' => Http::response([], 200),
        ]);

        $summary = app(FocusKeywordSyncService::class)->syncBatch($staff, limit: 20);

        $this->assertSame(2, $summary['scanned']);
        $this->assertSame(0, $summary['synced_yoast']);
        $this->assertSame(0, $summary['empty']);
        $this->assertSame(2, $summary['unavailable']);

        $productNoKeyword->refresh();
        $this->assertNull($productNoKeyword->focus_keyword);
        $this->assertSame(FocusKeywordSource::None, $productNoKeyword->focus_keyword_source);

        $productWithManualKeyword->refresh();
        $this->assertSame('mesin absensi wajah', $productWithManualKeyword->focus_keyword);
        $this->assertSame(FocusKeywordSource::Manual, $productWithManualKeyword->focus_keyword_source);
        $this->assertSame('mesin absensi wajah', $productWithManualKeyword->manual_focus_keyword);
    }
}
