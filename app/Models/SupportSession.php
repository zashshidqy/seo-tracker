<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'master_admin_id',
    'company_id',
    'access_mode',
    'reason',
    'started_at',
    'expires_at',
    'ended_at',
    'ended_reason',
    'ip_address',
])]
class SupportSession extends Model
{
    public const MODE_READ_ONLY = 'read_only';

    public const MODE_READ_WRITE = 'read_write';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->ended_at === null && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    public function isReadOnly(): bool
    {
        return $this->access_mode !== self::MODE_READ_WRITE;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function masterAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'master_admin_id');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
