<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'connection_id',
    'sync_history_id',
    'property_hash',
    'search_type',
    'device',
    'country_code',
    'query',
    'query_hash',
    'data_date',
    'clicks',
    'impressions',
    'ctr',
    'avg_position',
])]
class KeywordDailyMetric extends Model
{
    public static function hashQuery(string $query): string
    {
        $normalized = trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($query, 'UTF-8')));

        return hash('sha256', $normalized);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data_date' => 'date',
            'clicks' => 'integer',
            'impressions' => 'integer',
            'ctr' => 'float',
            'avg_position' => 'float',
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
     * @return BelongsTo<KeywordSyncHistory, $this>
     */
    public function syncHistory(): BelongsTo
    {
        return $this->belongsTo(KeywordSyncHistory::class, 'sync_history_id');
    }
}
