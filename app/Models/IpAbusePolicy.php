<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'ip_hmac',
    'ip_prefix',
    'policy_type',
    'reason',
    'expires_at',
    'created_by',
])]
class IpAbusePolicy extends Model
{
    public const TYPE_ALLOWLIST = 'allowlist';

    public const TYPE_BLOCKLIST = 'blocklist';

    public const TYPE_COOLDOWN = 'cooldown';

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
