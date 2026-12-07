<?php

namespace Database\Factories;

use App\Enums\GscReportType;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GscPerformanceRow>
 */
class GscPerformanceRowFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $propertyUrl = 'sc-domain:demo.example.test';
        $schema = ['page'];
        $dimensions = ['page' => 'https://demo.example.test/articles/'.fake()->unique()->slug(2)];

        return [
            'connection_id' => GscConnection::factory(),
            'sync_run_id' => GscSyncRun::factory(),
            'property_url' => $propertyUrl,
            'property_hash' => GscPerformanceRow::hashProperty($propertyUrl),
            'report_type' => GscReportType::Web,
            'start_date' => now()->subDays(28)->toDateString(),
            'end_date' => now()->subDays(2)->toDateString(),
            'dimension_schema' => $schema,
            'dimensions' => $dimensions,
            'dimensions_hash' => GscPerformanceRow::hashDimensions($schema, $dimensions),
            'clicks' => 25,
            'impressions' => 500,
            'ctr' => 0.05,
            'position' => 8.40,
        ];
    }
}
