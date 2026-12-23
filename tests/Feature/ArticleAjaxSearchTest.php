<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Audit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleAjaxSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_endpoint_requires_authentication_and_returns_only_published_posts(): void
    {
        $this->getJson(route('articles.search', ['q' => 'cctv']))
            ->assertUnauthorized();

        $staff = User::factory()->create([
            'role' => UserRole::SeoStaff,
            'is_active' => true,
        ]);

        $published = Article::factory()->create([
            'title' => 'Panduan Memilih Kunci Kartu Hotel',
            'url' => 'https://asatechid.com/panduan-kunci-kartu-hotel',
            'normalized_url' => 'https://asatechid.com/panduan-kunci-kartu-hotel',
            'focus_keyword' => 'kunci kartu hotel',
            'wp_post_type' => 'post',
            'wp_post_status' => 'publish',
            'is_active' => true,
        ]);

        // Must be excluded: page, portfolio, product, draft, inactive.
        Article::factory()->create([
            'title' => 'Halaman Kunci Kartu Hotel',
            'normalized_url' => 'https://asatechid.com/halaman-kunci-kartu-hotel',
            'wp_post_type' => 'page',
            'wp_post_status' => 'publish',
            'is_active' => true,
        ]);
        Article::factory()->create([
            'title' => 'Portfolio Kunci Kartu Hotel',
            'normalized_url' => 'https://asatechid.com/pgs-portfolio/kunci-kartu-hotel',
            'wp_post_type' => 'pgs-portfolio',
            'wp_post_status' => 'publish',
            'is_active' => true,
        ]);
        Article::factory()->create([
            'title' => 'Draft Kunci Kartu Hotel',
            'normalized_url' => 'https://asatechid.com/draft-kunci-kartu-hotel',
            'wp_post_type' => 'post',
            'wp_post_status' => 'draft',
            'is_active' => true,
        ]);

        // Search by title
        $this->actingAs($staff)
            ->getJson(route('articles.search', ['q' => 'Kunci Kartu']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id)
            ->assertJsonPath('data.0.slug', 'panduan-kunci-kartu-hotel')
            ->assertJsonPath('data.0.focus_keyword', 'kunci kartu hotel');

        // Search by slug
        $this->actingAs($staff)
            ->getJson(route('articles.search', ['q' => 'panduan-kunci-kartu']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id);

        // Search by URL
        $this->actingAs($staff)
            ->getJson(route('articles.search', ['q' => 'https://asatechid.com/panduan-kunci']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id);

        // Empty result
        $this->actingAs($staff)
            ->getJson(route('articles.search', ['q' => 'tidak-ada-artikel-ini']))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_endpoint_supports_pagination_and_has_audits_filter(): void
    {
        $management = User::factory()->create([
            'role' => UserRole::Management,
            'is_active' => true,
        ]);

        $articles = Article::factory()->count(15)->create([
            'wp_post_type' => 'post',
            'wp_post_status' => 'publish',
            'is_active' => true,
        ]);

        Audit::factory()->create(['article_id' => $articles[0]->id]);
        Audit::factory()->create(['article_id' => $articles[1]->id]);

        // Paginated default 10 per page
        $this->actingAs($management)
            ->getJson(route('articles.search', ['page' => 1]))
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 15)
            ->assertJsonPath('meta.has_more', true);

        $this->actingAs($management)
            ->getJson(route('articles.search', ['page' => 2]))
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.has_more', false);

        // has_audits filter returns only audited published posts
        $this->actingAs($management)
            ->getJson(route('articles.search', ['has_audits' => 1]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_ai_assistant_and_audit_compare_use_reusable_ajax_article_search_component(): void
    {
        $staff = User::factory()->create([
            'role' => UserRole::SeoStaff,
            'is_active' => true,
        ]);

        $article = Article::factory()->create([
            'title' => 'Artikel Uji AJAX Search',
            'normalized_url' => 'https://asatechid.com/artikel-uji-ajax',
            'wp_post_type' => 'post',
            'wp_post_status' => 'publish',
            'is_active' => true,
        ]);

        Audit::factory()->create(['article_id' => $article->id]);

        $this->actingAs($staff)
            ->get(route('ai.assistant.index', ['article_id' => $article->id]))
            ->assertOk()
            ->assertSee('data-article-search', false)
            ->assertSee('Artikel Uji AJAX Search');

        $this->actingAs($staff)
            ->get(route('audits.compare', ['article_id' => $article->id]))
            ->assertOk()
            ->assertSee('data-article-search', false)
            ->assertSee('data-has-audits="1"', false)
            ->assertSee('Artikel Uji AJAX Search');
    }
}
