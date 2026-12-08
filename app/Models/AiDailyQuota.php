<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'usage_date',
    'daily_limit',
    'reserved_credits',
    'used_credits',
    'cache_hits',
    'failed_requests',
    'rate_limited_requests',
    'input_tokens',
    'output_tokens',
    'last_request_at',
])]
class AiDailyQuota extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'daily_limit' => 'integer',
            'reserved_credits' => 'integer',
            'used_credits' => 'integer',
            'cache_hits' => 'integer',
            'failed_requests' => 'integer',
            'rate_limited_requests' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'last_request_at' => 'datetime',
        ];
    }

    /**
     * Always persist YYYY-MM-DD consistently across MySQL and SQLite.
     *
     * @return Attribute<CarbonImmutable|null, string|CarbonImmutable|\DateTimeInterface|null>
     */
    protected function usageDate(): Attribute
    {
        return Attribute::make(
            get: static fn (mixed $value): ?CarbonImmutable => $value !== null
                ? CarbonImmutable::parse((string) $value)->startOfDay()
                : null,
            set: static fn (mixed $value): ?string => $value !== null
                ? CarbonImmutable::parse($value)->toDateString()
                : null,
        );
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
