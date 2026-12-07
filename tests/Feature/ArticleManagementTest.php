<?php

namespace Tests\Feature;

use App\Jobs\ImportSitemapJob;
use App\Models\ApplicationSetting;
use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ArticleManagementTest extends TestCase
{
    use RefreshDatabase;

    private function seedAllowlist(array $hosts = ['blog.example.test']): void
    {
        ApplicationSetting::query()->updateOrCreate(
            ['key' => 'allowed_hosts'],
            ['value' => json_encode($hosts, JSON_THROW_ON_ERROR), 'type' => 'json']
        );
    }

    public function test_staff_can_add_allowlisted_article_and_external_or_duplicate_urls_are_rejected(): void
    {
        $this->seedAllowlist(['blog.example.test']);
        $staff = User::factory()->seoStaff()->create();

        // TC-004: Allowlisted URL succeeds.
        $this->actingAs($staff)
            ->post(route('articles.store'), [
                'title' => 'Artikel Panduan SEO',
                'url' => 'HTTPS://Blog.Example.Test/panduan-seo/#top',
                'focus_keyword' => 'panduan seo',
                'is_active' => '1',
            ])
            ->assertRedirect(route('articles.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('articles', [
            'normalized_url' => 'https://blog.example.test/panduan-seo',
            'focus_keyword' => 'panduan seo',
            'source' => 'manual',
        ]);

        // Duplicate after normalization is rejected.
        $this->actingAs($staff)
            ->from(route('articles.create'))
            ->post(route('articles.store'), [
                'url' => 'https://blog.example.test/panduan-seo/',
            ])
            ->assertRedirect(route('articles.create'))
            ->assertSessionHasErrors('url');

        // TC-005: Outside allowlist is rejected.
        $this->actingAs($staff)
            ->from(route('articles.create'))
            ->post(route('articles.store'), [
                'url' => 'https://evil.other-domain.test/hijack',
            ])
            ->assertRedirect(route('articles.create'))
            ->assertSessionHasErrors('url');
    }

    public function test_role_authorization_is_enforced_across_article_routes(): void
    {
        $this->seedAllowlist(['blog.example.test']);
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();

        $article = Article::factory()->create([
            'created_by' => $staff->id,
            'url' => 'https://blog.example.test/post-1',
            'normalized_url' => 'https://blog.example.test/post-1',
        ]);

        // Management is strictly read-only.
        $this->actingAs($management)->get(route('articles.index'))->assertOk()->assertSee('post-1');
        $this->actingAs($management)->get(route('articles.create'))->assertForbidden();
        $this->actingAs($management)->post(route('articles.store'), ['url' => 'https://blog.example.test/post-2'])->assertForbidden();
        $this->actingAs($management)->delete(route('articles.destroy', $article))->assertForbidden();

        // SEO Staff can edit, cannot archive (DELETE).
        $this->actingAs($staff)->put(route('articles.update', $article), [
            'title' => 'Judul Diperbarui',
            'url' => 'https://blog.example.test/post-1',
            'focus_keyword' => 'seo',
            'is_active' => '1',
        ])->assertRedirect(route('articles.index'));

        $this->actingAs($staff)->delete(route('articles.destroy', $article))->assertForbidden();

        // Admin can archive (soft delete + inactive).
        $this->actingAs($admin)->delete(route('articles.destroy', $article))->assertRedirect(route('articles.index'));
        $this->assertSoftDeleted('articles', ['id' => $article->id]);
        $this->assertFalse($article->fresh()->is_active);
    }

    public function test_csv_import_imports_valid_rows_skips_duplicates_and_reports_invalid_rows(): void
    {
        $this->seedAllowlist(['blog.example.test']);
        $staff = User::factory()->seoStaff()->create();

        $csvContent = implode("\n", [
            'url,title,focus_keyword',
            'https://blog.example.test/csv-artikel-1,Artikel Satu,seo dasar',
            'https://blog.example.test/csv-artikel-1/,Duplikat Dalam Batch,seo dasar',
            'https://outside.invalid/forbidden,Domain Luar,hack',
            'javascript:alert(1),XSS URL,',
            'https://blog.example.test/csv-artikel-2,Artikel Dua,audit html',
        ]);

        $file = UploadedFile::fake()->createWithContent('articles.csv', $csvContent);

        $response = $this->actingAs($staff)->post(route('articles.import.csv'), [
            'csv_file' => $file,
        ]);

        $response->assertRedirect(route('articles.index'));
        $response->assertSessionHas('import_summary', function (array $summary): bool {
            return $summary['imported'] === 2
                && $summary['skipped_duplicate'] === 1
                && $summary['invalid'] === 2
                && count($summary['errors']) === 2;
        });

        $this->assertDatabaseCount('articles', 2);
        $this->assertDatabaseHas('articles', [
            'normalized_url' => 'https://blog.example.test/csv-artikel-1',
            'source' => 'csv',
        ]);
    }

    public function test_sitemap_import_handles_sitemap_index_filters_non_articles_and_blocks_xxe(): void
    {
        $this->seedAllowlist(['blog.example.test']);
        $staff = User::factory()->seoStaff()->create();

        $sitemapIndexXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <sitemap><loc>https://blog.example.test/wp-sitemap-posts-1.xml</loc></sitemap>
  <sitemap><loc>https://outside.evil.test/sitemap.xml</loc></sitemap>
</sitemapindex>
XML;

        $childUrlsetXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>https://blog.example.test/panduan-wordpress-seo</loc></url>
  <url><loc>https://blog.example.test/panduan-wordpress-seo/</loc></url>
  <url><loc>https://blog.example.test/category/tutorial</loc></url>
  <url><loc>https://blog.example.test/tag/seo</loc></url>
  <url><loc>https://outside.evil.test/sneaky-post</loc></url>
</urlset>
XML;

        $xxeSitemapXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE foo [ <!ENTITY xxe SYSTEM "http://127.0.0.1/secret"> ]>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>&xxe;</loc></url>
</urlset>
XML;

        Http::fake([
            'https://blog.example.test/wp-sitemap.xml' => Http::response($sitemapIndexXml, 200),
            'https://blog.example.test/wp-sitemap-posts-1.xml' => Http::response($childUrlsetXml, 200),
            'https://blog.example.test/xxe-sitemap.xml' => Http::response($xxeSitemapXml, 200),
            'https://blog.example.test/redirect-evil.xml' => Http::response('', 302, ['Location' => 'https://outside.evil.test/pwn.xml']),
        ]);

        // TC-008: Valid sitemap index + child urlset.
        $response = $this->actingAs($staff)->post(route('articles.import.sitemap'), [
            'sitemap_url' => 'https://blog.example.test/wp-sitemap.xml',
            'run_mode' => 'sync',
        ]);

        $response->assertRedirect(route('articles.index'));
        $response->assertSessionHas('import_summary', function (array $summary): bool {
            return $summary['imported'] === 1
                && $summary['skipped_duplicate'] === 1
                && $summary['unsupported'] === 2
                && $summary['invalid'] === 1
                && $summary['failed'] === 1;
        });

        $this->assertDatabaseHas('articles', [
            'normalized_url' => 'https://blog.example.test/panduan-wordpress-seo',
            'source' => 'sitemap',
        ]);

        // TC-009: XXE sitemap rejected safely.
        $this->actingAs($staff)->post(route('articles.import.sitemap'), [
            'sitemap_url' => 'https://blog.example.test/xxe-sitemap.xml',
            'run_mode' => 'sync',
        ])->assertSessionHas('import_summary', fn (array $s): bool => $s['imported'] === 0 && $s['failed'] === 1);

        // Redirect outside allowlist blocked.
        $this->actingAs($staff)->post(route('articles.import.sitemap'), [
            'sitemap_url' => 'https://blog.example.test/redirect-evil.xml',
            'run_mode' => 'sync',
        ])->assertSessionHas('import_summary', fn (array $s): bool => $s['imported'] === 0 && $s['failed'] === 1);
    }

    public function test_sitemap_import_can_be_dispatched_to_queue(): void
    {
        Queue::fake();
        $this->seedAllowlist(['blog.example.test']);
        $staff = User::factory()->seoStaff()->create();

        $this->actingAs($staff)->post(route('articles.import.sitemap'), [
            'sitemap_url' => 'https://blog.example.test/wp-sitemap.xml',
            'run_mode' => 'queue',
        ])->assertRedirect(route('articles.index'));

        Queue::assertPushed(ImportSitemapJob::class, function (ImportSitemapJob $job) use ($staff): bool {
            return $job->sitemapUrl === 'https://blog.example.test/wp-sitemap.xml'
                && $job->userId === $staff->id;
        });
    }
}
