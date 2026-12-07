<?php

namespace Database\Factories;

use App\Enums\AuditStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Audit>
 */
class AuditFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'article_id' => Article::factory(),
            'user_id' => User::factory()->seoStaff(),
            'status' => AuditStatus::Completed,
            'seo_score' => 84.50,
            'coverage_pct' => 100.00,
            'scoring_version' => '1.0',
            'http_status' => 200,
            'final_url' => 'https://demo.example.test/articles/sample',
            'content_type' => 'text/html; charset=UTF-8',
            'error_code' => null,
            'error_message' => null,
            'started_at' => now()->subSeconds(3),
            'completed_at' => now(),
        ];
    }

    public function partial(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AuditStatus::Partial,
            'coverage_pct' => 72.00,
        ]);
    }

    public function blocked(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AuditStatus::Blocked,
            'seo_score' => null,
            'coverage_pct' => 0.00,
            'error_code' => 'ROBOTS_BLOCKED',
            'error_message' => 'Halaman diblokir oleh kebijakan robots.txt.',
        ]);
    }
}
