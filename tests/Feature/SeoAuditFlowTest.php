<?php

namespace Tests\Feature;

use App\Enums\AuditStatus;
use App\Jobs\RunSeoAuditJob;
use App\Models\ApplicationSetting;
use App\Models\Article;
use App\Models\Audit;
use App\Models\User;
use App\Services\Seo\Crawler\DnsResolverInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SeoAuditFlowTest extends TestCase
{
    use RefreshDatabase;

    private function setupAllowlistAndDns(): void
    {
        ApplicationSetting::query()->updateOrCreate(
            ['key' => 'allowed_hosts'],
            ['value' => json_encode(['blog.example.test'], JSON_THROW_ON_ERROR), 'type' => 'json']
        );

        $this->app->bind(DnsResolverInterface::class, static fn () => new class implements DnsResolverInterface
        {
            public function resolveAll(string $host): array
            {
                return strtolower($host) === 'blog.example.test' ? ['93.184.216.34'] : [];
            }
        });
    }

    public function test_staff_can_dispatch_audit_to_queue_and_management_is_forbidden(): void
    {
        Queue::fake();
        $this->setupAllowlistAndDns();

        $staff = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();
        $article = Article::factory()->create([
            'created_by' => $staff->id,
            'url' => 'https://blog.example.test/artikel-uji',
            'normalized_url' => 'https://blog.example.test/artikel-uji',
        ]);

        $this->actingAs($management)
            ->post(route('articles.audits.store', $article))
            ->assertForbidden();

        $response = $this->actingAs($staff)
            ->post(route('articles.audits.store', $article), ['run_mode' => 'queue']);

        $audit = Audit::query()->firstOrFail();
        $response->assertRedirect(route('audits.show', $audit));
        $this->assertSame(AuditStatus::Queued, $audit->status);

        Queue::assertPushed(RunSeoAuditJob::class, fn (RunSeoAuditJob $job): bool => $job->auditId === $audit->id);
    }

    public function test_sync_audit_persists_immutable_snapshots_checks_and_issues_and_renders_detail_page(): void
    {
        $this->setupAllowlistAndDns();

        $staff = User::factory()->seoStaff()->create();
        $article = Article::factory()->fromSitemap()->create([
            'created_by' => $staff->id,
            'title' => 'Artikel Audit Lengkap',
            'url' => 'https://blog.example.test/artikel-audit-lengkap',
            'normalized_url' => 'https://blog.example.test/artikel-audit-lengkap',
            'focus_keyword' => 'audit seo',
        ]);

        $htmlV1 = '<html><head><title>Artikel Audit SEO Pertama Untuk Uji Snapshot</title></head><body><article><h1>Artikel Audit SEO</h1><p>'.str_repeat('Konten audit seo artikel pertama. ', 20).'</p></article></body></html>';
        $htmlV2 = '<html><head><title>Artikel Audit SEO Kedua Yang Diperbaiki Lengkap</title><meta name="description" content="Deskripsi meta audit seo yang sudah diperbaiki agar lebih jelas dan informatif untuk pembaca."><link rel="canonical" href="https://blog.example.test/artikel-audit-lengkap"></head><body><article><h1>Artikel Audit SEO</h1><h2>Subjudul</h2><p>'.str_repeat('Konten audit seo artikel kedua. ', 20).'</p><a href="/terkait">Terkait</a></article></body></html>';

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response('', 404),
            'https://blog.example.test/artikel-audit-lengkap' => Http::sequence()
                ->push($htmlV1, 200, ['Content-Type' => 'text/html; charset=UTF-8'])
                ->push($htmlV2, 200, ['Content-Type' => 'text/html; charset=UTF-8']),
        ]);

        // Run first audit snapshot.
        $this->actingAs($staff)->post(route('articles.audits.store', $article), ['run_mode' => 'sync']);
        $firstAudit = Audit::query()->firstOrFail();

        $this->assertSame(21, $firstAudit->checks()->count());
        $this->assertGreaterThan(0, $firstAudit->issues()->count());
        $this->assertSame('1.0', $firstAudit->scoring_version);
        $this->assertNotNull($article->fresh()->last_audited_at);
        $firstScore = $firstAudit->seo_score;

        // TC-024: Re-audit creates a new snapshot without mutating the old snapshot.
        $this->actingAs($staff)->post(route('articles.audits.store', $article), ['run_mode' => 'sync']);
        $this->assertDatabaseCount('audits', 2);

        $secondAudit = Audit::query()->latest('id')->firstOrFail();
        $this->assertNotSame($firstAudit->id, $secondAudit->id);
        $this->assertSame($firstScore, $firstAudit->fresh()->seo_score);
        $this->assertGreaterThan($firstScore, $secondAudit->seo_score);

        // Index & Detail UI render cleanly for management (read-only).
        $management = User::factory()->management()->create();
        $this->actingAs($management)->get(route('audits.index'))->assertOk()->assertSee('Artikel Audit Lengkap');
        $this->actingAs($management)->get(route('audits.show', $secondAudit))
            ->assertOk()
            ->assertSee('bukan skor resmi Google')
            ->assertSee('META_TITLE')
            ->assertSee('v1.0');
    }

    public function test_robots_blocked_article_saves_blocked_snapshot_safely(): void
    {
        $this->setupAllowlistAndDns();

        $staff = User::factory()->seoStaff()->create();
        $article = Article::factory()->create([
            'created_by' => $staff->id,
            'url' => 'https://blog.example.test/private/locked-post',
            'normalized_url' => 'https://blog.example.test/private/locked-post',
        ]);

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response("User-agent: *\nDisallow: /private/\n", 200),
        ]);

        $this->actingAs($staff)->post(route('articles.audits.store', $article), ['run_mode' => 'sync']);

        $audit = Audit::query()->firstOrFail();
        $this->assertSame(AuditStatus::Blocked, $audit->status);
        $this->assertSame('ROBOTS_BLOCKED', $audit->error_code);
        $this->assertNull($audit->seo_score);
    }
}
