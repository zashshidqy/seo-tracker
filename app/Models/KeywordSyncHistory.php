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
    'sync_type',
    'status',
    'start_date',
    'end_date',
    'latest_data_date',
    'rows_received',
    'keywords_processed',
    'pages_processed',
    'error_code',
    'error_message',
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
            'start_date' => 'date',
            'end_date' => 'date',
            'latest_data_date' => 'date',
            'rows_received' => 'integer',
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

    public function isTerminal(): bool
    {
        return ! in_array($this->status, [SyncStatus::Queued, SyncStatus::Running], true);
    }
}
