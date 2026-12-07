<?php

namespace Database\Factories;

use App\Enums\GscDataState;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Models\GscConnection;
use App\Models\GscSyncRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GscSyncRun>
 */
class GscSyncRunFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'connection_id' => GscConnection::factory(),
            'property_url' => 'sc-domain:demo.example.test',
            'report_type' => GscReportType::Web,
            'start_date' => now()->subDays(28)->toDateString(),
            'end_date' => now()->subDays(2)->toDateString(),
            'dimension_schema' => ['page'],
            'data_state' => GscDataState::Final,
            'status' => SyncStatus::Completed,
            'rows_received' => 10,
            'error_code' => null,
            'error_message' => null,
            'started_at' => now()->subSeconds(5),
            'completed_at' => now(),
        ];
    }
}
