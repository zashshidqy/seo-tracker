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
    'annual_price_amount',
    'currency',
    'billing_cycle',
    'duration_days',
    'trial_days',
    'max_websites',
    'max_users',
    'max_articles',
    'max_audits_per_month',
    'max_crawls_per_month',
    'max_keywords',
    'ai_credits_daily',
    'ai_credits_monthly',
    'sync_limit_daily',
    'history_retention_days',
    'features',
    'is_internal_plan',
    'is_trial_plan',
    'status',
    'is_active',
    'sort_order',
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
            'annual_price_amount' => 'integer',
            'duration_days' => 'integer',
            'trial_days' => 'integer',
            'max_websites' => 'integer',
            'max_users' => 'integer',
            'max_articles' => 'integer',
            'max_audits_per_month' => 'integer',
            'max_crawls_per_month' => 'integer',
            'max_keywords' => 'integer',
            'ai_credits_daily' => 'integer',
            'ai_credits_monthly' => 'integer',
            'sync_limit_daily' => 'integer',
            'history_retention_days' => 'integer',
            'features' => 'array',
            'is_internal_plan' => 'boolean',
            'is_trial_plan' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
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
