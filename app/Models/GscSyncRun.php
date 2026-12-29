<?php

namespace App\Models;

use App\Enums\GscDataState;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GscSyncRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'website_id',
    'connection_id',
    'property_url',
    'report_type',
    'start_date',
    'end_date',
    'dimension_schema',
    'data_state',
    'status',
    'source',
    'rows_received',
    'error_code',
    'error_message',
    'started_at',
    'completed_at',
])]
class GscSyncRun extends Model
{
    /** @use HasFactory<GscSyncRunFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'report_type' => GscReportType::class,
            'data_state' => GscDataState::class,
            'status' => SyncStatus::class,
            'dimension_schema' => 'array',
            'rows_received' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return Attribute<CarbonImmutable|null, string|\DateTimeInterface|null>
     */
    protected function startDate(): Attribute
    {
        return Attribute::make(
            get: static fn (mixed $value): ?CarbonImmutable => filled($value) ? CarbonImmutable::parse((string) $value)->startOfDay() : null,
            set: static fn (mixed $value): ?string => filled($value) ? CarbonImmutable::parse($value)->toDateString() : null,
        );
    }

    /**
     * @return Attribute<CarbonImmutable|null, string|\DateTimeInterface|null>
     */
    protected function endDate(): Attribute
    {
        return Attribute::make(
            get: static fn (mixed $value): ?CarbonImmutable => filled($value) ? CarbonImmutable::parse((string) $value)->startOfDay() : null,
            set: static fn (mixed $value): ?string => filled($value) ? CarbonImmutable::parse($value)->toDateString() : null,
        );
    }

    /**
     * @return BelongsTo<GscConnection, $this>
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(GscConnection::class, 'connection_id');
    }

    /**
     * @return HasMany<GscPerformanceRow, $this>
     */
    public function performanceRows(): HasMany
    {
        return $this->hasMany(GscPerformanceRow::class, 'sync_run_id');
    }
}
