<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'website_id',
    'triggered_by',
    'status',
    'discovery_source',
    'keywords_analyzed',
    'candidates_found',
    'competitors_created',
    'source_diagnostics',
    'error_message',
    'started_at',
    'completed_at',
])]
class CompetitorDiscoveryRun extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_DISCOVERING = 'discovering';

    public const STATUS_DISCOVERED = 'discovered';

    public const STATUS_CRAWLING = 'crawling';

    public const STATUS_ANALYZING = 'analyzing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_FAILED = 'failed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_diagnostics' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_QUEUED => 'Queued',
            self::STATUS_DISCOVERING => 'Discovering',
            self::STATUS_DISCOVERED => 'Discovered',
            self::STATUS_CRAWLING => 'Crawling',
            self::STATUS_ANALYZING => 'Analyzing',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_PARTIAL => 'Partial',
            self::STATUS_FAILED => 'Failed',
            default => ucfirst((string) $this->status),
        };
    }

    public function statusBadgeVariant(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'pass',
            self::STATUS_PARTIAL => 'warning',
            self::STATUS_FAILED => 'fail',
            self::STATUS_QUEUED, self::STATUS_DISCOVERING, self::STATUS_CRAWLING, self::STATUS_ANALYZING => 'info',
            default => 'neutral',
        };
    }

    /**
     * @return BelongsTo<Website, $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
