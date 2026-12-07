<?php

namespace Database\Factories;

use App\Enums\ArticleSource;
use App\Models\Article;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slug = fake()->unique()->slug(3);
        $url = "https://demo.example.test/articles/{$slug}";

        return [
            'created_by' => User::factory()->seoStaff(),
            'title' => fake()->sentence(6),
            'url' => $url,
            'normalized_url' => $url,
            'normalized_url_hash' => Article::hashNormalizedUrl($url),
            'focus_keyword' => fake()->optional()->words(2, true),
            'source' => ArticleSource::Manual,
            'is_active' => true,
            'last_audited_at' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function fromSitemap(): static
    {
        return $this->state(fn (array $attributes) => [
            'source' => ArticleSource::Sitemap,
        ]);
    }
}
