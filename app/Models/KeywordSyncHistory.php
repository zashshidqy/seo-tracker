<?php

namespace App\Models;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'connection_id',
    'triggered_by',
    'property_url',
    'search_type',
    'sync_scope',
    'device',
    'country_code',
    'dimensions_used',
    'sync_type',
    'status',
    'start_date',
    'end_date',
    'latest_data_date',
    'rows_received',
    'requests_count',
    'rows_saved',
    'rows_updated',
    'duplicates_prevented',
    'fetch_completed',
    'duration_ms',
    'keywords_processed',
    'pages_processed',
    'error_code',
    'error_message',
    'audit_metadata',
    'started_at',
    'finished_at',
])]
class KeywordSyncHistory extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SyncStatus::class,
            'dimensions_used' => 'array',
            'audit_metadata' => 'array',
            'start_date' => 'date',
            'end_date' => 'date',
            'latest_data_date' => 'date',
            'rows_received' => 'integer',
            'requests_count' => 'integer',
            'rows_saved' => 'integer',
            'rows_updated' => 'integer',
            'duplicates_prevented' => 'integer',
            'fetch_completed' => 'boolean',
            'duration_ms' => 'integer',
            'keywords_processed' => 'integer',
            'pages_processed' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<GscConnection, $this>
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(GscConnection::class, 'connection_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function syncTypeLabel(): string
    {
        return $this->sync_type === 'automatic' ? 'Otomatis (Mingguan)' : 'Manual';
    }

    public function scopeLabel(): string
    {
        return match ($this->sync_scope) {
            'keyword_monitor' => 'Keyword Monitor (query)',
            'article_performance' => 'Article Performance (query + page)',
            default => 'Keyword & Article (GSC)',
        };
    }

    public function deviceLabel(): string
    {
        return match ($this->device) {
            'desktop' => 'Desktop',
            'mobile' => 'Mobile',
            'desktop_mobile' => 'Desktop & Mobile (Terpisah)',
            default => 'Semua Perangkat',
        };
    }

    public function countryLabel(): string
    {
        return match (strtoupper((string) $this->country_code)) {
            'ID' => 'Indonesia (ID)',
            default => 'Semua Negara',
        };
    }

    public function statusLabelIndonesian(): string
    {
        return match ($this->status) {
            SyncStatus::Queued => 'Menunggu',
            SyncStatus::Running => 'Sedang berjalan',
            SyncStatus::Completed => 'Berhasil',
            SyncStatus::Failed => 'Gagal',
            default => 'Tidak diketahui',
        };
    }

    public function statusBadgeVariant(): string
    {
        return match ($this->status) {
            SyncStatus::Completed => 'pass',
            SyncStatus::Queued, SyncStatus::Running => 'warning',
            SyncStatus::Failed => 'fail',
            default => 'neutral',
        };
    }

    public function isTerminal(): bool
    {
        return ! in_array($this->status, [SyncStatus::Queued, SyncStatus::Running], true);
    }
}
