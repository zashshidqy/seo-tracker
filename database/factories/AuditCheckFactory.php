<?php

namespace Database\Factories;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Models\Audit;
use App\Models\AuditCheck;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditCheck>
 */
class AuditCheckFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'audit_id' => Audit::factory(),
            'category' => CheckCategory::Metadata,
            'check_key' => 'META_TITLE_'.fake()->unique()->numberBetween(1, 9999),
            'status' => CheckStatus::Pass,
            'score_awarded' => 8.00,
            'score_possible' => 8.00,
            'details' => ['length' => 54],
            'message' => 'Tag title tersedia dengan panjang memadai.',
            'recommendation' => null,
        ];
    }
}
