<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id',
    'user_id',
    'subscription_plan_id',
    'status',
    'billing_cycle',
    'is_internal_exempt',
    'trial_starts_at',
    'trial_ends_at',
    'starts_at',
    'ends_at',
    'grace_ends_at',
    'deletion_scheduled_at',
    'deleted_data_at',
    'last_reminder_key',
    'last_reminder_sent_at',
    'cancelled_at',
    'suspended_at',
    'auto_renew',
    'custom_limits',
    'plan_snapshot',
    'notes',
    'assigned_by',
])]
class Subscription extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'is_internal_exempt' => 'boolean',
            'auto_renew' => 'boolean',
            'trial_starts_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'deletion_scheduled_at' => 'datetime',
            'deleted_data_at' => 'datetime',
            'last_reminder_sent_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'suspended_at' => 'datetime',
            'custom_limits' => 'array',
            'plan_snapshot' => 'array',
        ];
    }

    public function remainingTrialDays(): ?int
    {
        if ($this->status !== SubscriptionStatus::Trial || $this->trial_ends_at === null) {
            return null;
        }

        if ($this->trial_ends_at->isPast()) {
            return 0;
        }

        return max(1, (int) ceil(now()->diffInSeconds($this->trial_ends_at) / 86400));
    }

    public function isTrialExpired(): bool
    {
        return $this->status === SubscriptionStatus::Trial
            && $this->trial_ends_at !== null
            && $this->trial_ends_at->isPast();
    }

    public function isPeriodExpired(): bool
    {
        return $this->status === SubscriptionStatus::Active
            && $this->ends_at !== null
            && $this->ends_at->isPast();
    }

    public function effectiveLimit(string $limitKey): ?int
    {
        $custom = is_array($this->custom_limits) ? $this->custom_limits : [];
        if (array_key_exists($limitKey, $custom)) {
            return $custom[$limitKey] !== null ? (int) $custom[$limitKey] : null;
        }

        $snapshot = is_array($this->plan_snapshot) ? $this->plan_snapshot : [];
        if (array_key_exists($limitKey, $snapshot)) {
            return $snapshot[$limitKey] !== null ? (int) $snapshot[$limitKey] : null;
        }

        $planValue = $this->plan?->{$limitKey};

        return $planValue !== null ? (int) $planValue : null;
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
     * @return BelongsTo<SubscriptionPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    /**
     * @return HasMany<SubscriptionHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(SubscriptionHistory::class);
    }
}
