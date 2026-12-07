<?php

namespace App\Models;

use App\Enums\GscReportType;
use Carbon\CarbonImmutable;
use Database\Factories\GscPerformanceRowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'connection_id',
    'sync_run_id',
    'property_url',
    'property_hash',
    'report_type',
    'start_date',
    'end_date',
    'dimension_schema',
    'dimensions',
    'dimensions_hash',
    'clicks',
    'impressions',
    'ctr',
    'position',
])]
class GscPerformanceRow extends Model
{
    /** @use HasFactory<GscPerformanceRowFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (self $row): void {
            if (filled($row->property_url)) {
                $row->property_hash = self::hashProperty((string) $row->property_url);
            }

            if (is_array($row->dimension_schema) && is_array($row->dimensions)) {
                $row->dimensions_hash = self::hashDimensions($row->dimension_schema, $row->dimensions);
            }
        });
    }

    public static function hashProperty(string $propertyUrl): string
    {
        return hash('sha256', $propertyUrl);
    }

    /**
     * Build a deterministic SHA-256 hash from dimension schema + values.
     *
     * @param  list<string>  $dimensionSchema
     * @param  array<int|string, mixed>  $dimensions
     */
    public static function hashDimensions(array $dimensionSchema, array $dimensions): string
    {
        $orderedSchema = array_values($dimensionSchema);
        $canonicalValues = [];

        if (array_is_list($dimensions)) {
            foreach ($orderedSchema as $index => $key) {
                $canonicalValues[(string) $key] = isset($dimensions[$index]) ? (string) $dimensions[$index] : '';
            }
        } else {
            foreach ($orderedSchema as $key) {
                $canonicalValues[(string) $key] = isset($dimensions[$key]) ? (string) $dimensions[$key] : '';
            }
        }

        $payload = [
            'schema' => $orderedSchema,
            'dimensions' => $canonicalValues,
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'report_type' => GscReportType::class,
            'dimension_schema' => 'array',
            'dimensions' => 'array',
            'clicks' => 'integer',
            'impressions' => 'integer',
            'ctr' => 'float',
            'position' => 'float',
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
     * @return BelongsTo<GscSyncRun, $this>
     */
    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(GscSyncRun::class, 'sync_run_id');
    }
}
