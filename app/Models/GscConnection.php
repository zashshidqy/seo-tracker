<?php

namespace App\Models;

use App\Enums\GscConnectionStatus;
use Database\Factories\GscConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id',
    'website_id',
    'user_id',
    'google_subject',
    'google_email',
    'google_name',
    'property_url',
    'auth_mode',
    'connection_status',
    'encrypted_token',
    'token_expires_at',
    'connected_at',
    'last_tested_at',
    'last_synced_at',
    'disconnected_at',
    'last_error_code',
    'last_error_message',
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
            'last_tested_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'disconnected_at' => 'datetime',
        ];
    }

    public function isConnected(): bool
    {
        return $this->disconnected_at === null;
    }

    public function isServiceAccount(): bool
    {
        return ($this->auth_mode ?? 'oauth') === 'service_account';
    }

    public function isCsvImport(): bool
    {
        return ($this->auth_mode ?? 'oauth') === 'csv_import';
    }

    public function isOAuth(): bool
    {
        return ($this->auth_mode ?? 'oauth') === 'oauth';
    }

    public function statusEnum(): GscConnectionStatus
    {
        if (! $this->isConnected()) {
            return GscConnectionStatus::NotConnected;
        }

        return GscConnectionStatus::fromRaw($this->connection_status);
    }

    public function hasRefreshToken(): bool
    {
        $token = is_array($this->encrypted_token) ? $this->encrypted_token : [];

        return trim((string) ($token['refresh_token'] ?? '')) !== '';
    }

    public function verifiedGoogleEmail(): ?string
    {
        if (filled($this->google_email)) {
            return (string) $this->google_email;
        }

        return null;
    }

    public function displayAccount(): string
    {
        if (filled($this->google_email)) {
            return (string) $this->google_email;
        }

        if (filled($this->google_name)) {
            return (string) $this->google_name;
        }

        return 'Akun Google Terhubung (Email tidak tersedia — perlu reconnect)';
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Website, $this>
     */
    public function websites(): HasMany
    {
        return $this->hasMany(Website::class, 'gsc_connection_id');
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
