<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'name',
    'description',
    'price_amount',
    'currency',
    'duration_days',
    'trial_days',
    'max_websites',
    'max_articles',
    'max_audits_per_month',
    'max_keywords',
    'ai_credits_daily',
    'sync_limit_daily',
    'features',
    'is_internal_plan',
    'is_active',
])]
class SubscriptionPlan extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_amount' => 'integer',
            'duration_days' => 'integer',
            'trial_days' => 'integer',
            'max_websites' => 'integer',
            'max_articles' => 'integer',
            'max_audits_per_month' => 'integer',
            'max_keywords' => 'integer',
            'ai_credits_daily' => 'integer',
            'sync_limit_daily' => 'integer',
            'features' => 'array',
            'is_internal_plan' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function hasFeature(string $feature): bool
    {
        $features = is_array($this->features) ? $this->features : [];

        return (bool) ($features[$feature] ?? false);
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'subscription_plan_id');
    }
}
