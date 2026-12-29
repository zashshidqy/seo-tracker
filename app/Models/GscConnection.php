<?php

namespace App\Models;

use Database\Factories\GscConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'website_id',
    'user_id',
    'google_subject',
    'property_url',
    'encrypted_token',
    'token_expires_at',
    'connected_at',
    'disconnected_at',
])]
#[Hidden(['encrypted_token'])]
class GscConnection extends Model
{
    /** @use HasFactory<GscConnectionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'encrypted_token' => 'encrypted:array',
            'token_expires_at' => 'datetime',
            'connected_at' => 'datetime',
            'disconnected_at' => 'datetime',
        ];
    }

    public function isConnected(): bool
    {
        return $this->disconnected_at === null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<GscSyncRun, $this>
     */
    public function syncRuns(): HasMany
    {
        return $this->hasMany(GscSyncRun::class, 'connection_id');
    }

    /**
     * @return HasMany<GscPerformanceRow, $this>
     */
    public function performanceRows(): HasMany
    {
        return $this->hasMany(GscPerformanceRow::class, 'connection_id');
    }
}
