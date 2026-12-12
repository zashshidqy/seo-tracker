<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SerpSyncHistory extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'triggered_by',
        'managed_keyword_id',
        'device_scope',
        'provider',
        'sync_type',
        'status',
        'total_checks',
        'completed_checks',
        'failed_checks',
        'api_requests_count',
        'estimated_cost_usd',
        'started_at',
        'finished_at',
        'duration_ms',
        'error_code',
        'error_message',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'total_checks' => 'integer',
            'completed_checks' => 'integer',
            'failed_checks' => 'integer',
            'api_requests_count' => 'integer',
            'estimated_cost_usd' => 'float',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'duration_ms' => 'integer',
            'meta' => 'array',
        ];
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function managedKeyword(): BelongsTo
    {
        return $this->belongsTo(ManagedKeyword::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(SerpRankSnapshot::class, 'sync_history_id');
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_PARTIAL, self::STATUS_FAILED], true);
    }

    public function statusLabelIndonesian(): string
    {
        return match ($this->status) {
            self::STATUS_QUEUED => 'Menunggu',
            self::STATUS_RUNNING => 'Berjalan',
            self::STATUS_COMPLETED => 'Berhasil',
            self::STATUS_PARTIAL => 'Sebagian Berhasil',
            self::STATUS_FAILED => 'Gagal',
            default => ucfirst((string) $this->status),
        };
    }

    public function statusBadgeVariant(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'pass',
            self::STATUS_PARTIAL, self::STATUS_QUEUED, self::STATUS_RUNNING => 'warning',
            self::STATUS_FAILED => 'fail',
            default => 'neutral',
        };
    }

    public function deviceScopeLabel(): string
    {
        return match ($this->device_scope) {
            'desktop' => 'Desktop',
            'mobile' => 'Mobile',
            default => 'Desktop & Mobile',
        };
    }
}
