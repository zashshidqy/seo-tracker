<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Audit;
use App\Models\SeoIssue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternshipReportScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_extension_routes_return_404_by_default(): void
    {
        $admin = User::factory()->masterAdmin()->create();

        $disabledGetRoutes = [
            '/keywords',
            '/article-performance',
            '/serp-ranking',
            '/manage-keywords',
        ];

        foreach ($disabledGetRoutes as $uri) {
            $this->actingAs($admin)
                ->get($uri)
                ->assertNotFound();
        }

        $this->actingAs($admin)->post('/keywords/sync')->assertNotFound();
        $this->actingAs($admin)->post('/article-performance/sync')->assertNotFound();

        // AI Assistant is restored by default, and can still be disabled cleanly via feature flag.
        $this->actingAs($admin)->get('/ai-seo-assistant')->assertOk();
        $this->actingAs($admin)->get('/ai-usage')->assertOk();
        $this->actingAs($admin)->get('/ai-usage/admin')->assertOk();

        config(['seo.features.ai_assistant' => false]);
        $this->actingAs($admin)->get('/ai-seo-assistant')->assertNotFound();
        $this->actingAs($admin)->post('/ai-seo-assistant/analyze')->assertNotFound();
    }

    public function test_core_pages_do_not_expose_disabled_feature_navigation_or_actions(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $article = Article::factory()->create();
        $audit = Audit::factory()->create(['article_id' => $article->id]);
        $issue = SeoIssue::factory()->create(['audit_id' => $audit->id]);

        $coreUrls = [
            route('dashboard'),
            route('articles.index'),
            route('articles.show', $article),
            route('audits.index'),
            route('audits.show', $audit),
            route('audits.compare'),
            route('seo-issues.index'),
            route('seo-issues.show', $issue),
            route('performance.index'),
            route('reports.index'),
            route('google.connection.show'),
            route('settings.edit'),
            route('users.index'),
            route('operations.index'),
            route('profile.show'),
        ];

        foreach ($coreUrls as $url) {
            $response = $this->actingAs($admin)->get($url);
            $response->assertOk();
            $response->assertDontSee('Keyword Monitor');
            $response->assertDontSee('Article Performance');
            $response->assertSee('AI SEO Assistant');
            $response->assertSee('AI Usage &amp; Credits', false);
            $response->assertSee('AI Admin &amp; Quotas', false);
        }
    }

    public function test_extension_modules_can_be_reenabled_nondestructively_via_feature_flags(): void
    {
        $admin = User::factory()->masterAdmin()->create();

        config([
            'seo.features.keyword_monitor' => true,
            'seo.features.article_performance' => true,
            'seo.features.ai_assistant' => true,
        ]);

        $this->actingAs($admin)->get('/keywords')->assertOk();
        $this->actingAs($admin)->get('/article-performance')->assertOk();
        $this->actingAs($admin)->get('/ai-seo-assistant')->assertOk();
        $this->actingAs($admin)->get('/ai-usage')->assertOk();
        $this->actingAs($admin)->get('/ai-usage/admin')->assertOk();
    }
}
