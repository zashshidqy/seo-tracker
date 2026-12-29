<?php

namespace Tests\Feature;

use App\Enums\FocusKeywordSource;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\User;
use App\Services\Monitoring\SystemHealthService;
use App\Services\Seo\Crawler\DnsResolverInterface;
use App\Services\Seo\SeoAuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OptionalYoastIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('seo.allowed_hosts', ['standalone.example.test']);
        $this->app->bind(DnsResolverInterface::class, static fn () => new class implements DnsResolverInterface
        {
            public function resolveAll(string $host): array
            {
                return strtolower($host) === 'standalone.example.test' ? ['93.184.216.34'] : [];
            }
        });
    }

    public function test_absence_of_yoast_is_not_a_connection_warning_and_core_audit_works_standalone(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        // Historical Yoast article preserved alongside standalone manual-keyword article
        $legacyYoastArticle = Article::factory()->create([
            'created_by' => $staff->id,
            'url' => 'https://standalone.example.test/artikel-lama',
            'normalized_url' => 'https://standalone.example.test/artikel-lama',
            'focus_keyword' => 'keyword historis yoast',
            'focus_keyword_source' => FocusKeywordSource::Yoast,
            'yoast_focus_keyword' => 'keyword historis yoast',
            'focus_keyword_synced_at' => now()->subDays(10),
        ]);

        $standaloneArticle = Article::factory()->create([
            'created_by' => $staff->id,
            'url' => 'https://standalone.example.test/artikel-tanpa-yoast',
            'normalized_url' => 'https://standalone.example.test/artikel-tanpa-yoast',
            'focus_keyword' => 'panduan keamanan web',
            'focus_keyword_source' => FocusKeywordSource::Manual,
            'manual_focus_keyword' => 'panduan keamanan web',
            'yoast_focus_keyword' => null,
            'focus_keyword_synced_at' => now(),
        ]);

        // Even if only non-Yoast articles existed, SystemHealthService MUST report Connected (not Warning/Error)
        $legacyYoastArticle->update(['is_active' => false]);
        $health = app(SystemHealthService::class)->snapshot();
        $this->assertSame('Connected', $health['wordpress']['status']);
        $this->assertStringContainsString('opsional', $health['wordpress']['summary']);

        // Core SEO Checker audit executes cleanly on HTML metadata without requiring Yoast
        Http::fake([
            'https://standalone.example.test/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://standalone.example.test/artikel-tanpa-yoast' => Http::response(
                '<!doctype html><html lang="id"><head><title>Panduan Keamanan Web untuk Tim Internal Perusahaan</title><meta name="description" content="Pelajari panduan keamanan web menyeluruh untuk melindungi website dan aplikasi bisnis perusahaan Anda."></head><body><article><h1>Panduan Keamanan Web</h1><p>'.str_repeat('Panduan keamanan web modern bagi perusahaan. ', 25).'</p></article></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
        ]);

        $audit = app(SeoAuditService::class)->requestAudit($standaloneArticle, $staff, runSync: true);
        $this->assertNotNull($audit->seo_score);
        $this->assertGreaterThan(0.0, (float) $audit->seo_score);

        // Historical Yoast data remains completely intact
        $legacyYoastArticle->refresh();
        $this->assertSame('keyword historis yoast', $legacyYoastArticle->yoast_focus_keyword);
    }
}
