<?php

namespace App\Services\Subscriptions;

use App\Enums\SubscriptionMode;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

class SubscriptionEntitlementService
{
    public function __construct(
        private readonly SubscriptionSettingsService $settings,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function mode(): SubscriptionMode
    {
        return $this->settings->mode();
    }

    /**
     * Resolve latest subscription for a user and transition expired trials/periods safely
     * WITHOUT ever deleting user data, websites, articles, audits, or keyword history.
     */
    public function resolveForUser(User $user): ?Subscription
    {
        $subscription = Subscription::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        if ($subscription === null) {
            return null;
        }

        if (! $subscription->is_internal_exempt && ($subscription->isTrialExpired() || $subscription->isPeriodExpired())) {
            $oldStatus = $subscription->status->value;
            $subscription->update(['status' => SubscriptionStatus::Expired]);

            SubscriptionHistory::query()->create([
                'subscription_id' => $subscription->id,
                'actor_id' => null,
                'event' => 'subscription.expired',
                'old_status' => $oldStatus,
                'new_status' => SubscriptionStatus::Expired->value,
                'old_plan_id' => $subscription->subscription_plan_id,
                'new_plan_id' => $subscription->subscription_plan_id,
                'metadata' => ['reason' => 'period_or_trial_ended'],
            ]);

            $subscription->refresh();
        }

        return $subscription;
    }

    /**
     * Backend feature entitlement check — strictly separated from RBAC roles/permissions.
     *
     * @return array{allowed: bool, status: string, reason: ?string}
     */
    public function canUseFeature(User $user, string $feature): array
    {
        if ($this->mode() === SubscriptionMode::Internal) {
            $sub = $this->resolveForUser($user);
            if ($sub !== null && $sub->status === SubscriptionStatus::Suspended) {
                return [
                    'allowed' => false,
                    'status' => $sub->status->value,
                    'reason' => 'Langganan akun ini sedang ditangguhkan oleh Administrator.',
                ];
            }

            return ['allowed' => true, 'status' => 'internal', 'reason' => null];
        }

        $subscription = $this->resolveForUser($user);

        if ($subscription === null) {
            return [
                'allowed' => false,
                'status' => 'none',
                'reason' => 'Akun belum memiliki paket langganan aktif pada Commercial Mode.',
            ];
        }

        if ($subscription->is_internal_exempt || $subscription->status === SubscriptionStatus::Internal) {
            return ['allowed' => true, 'status' => SubscriptionStatus::Internal->value, 'reason' => null];
        }

        if (! $subscription->status->grantsAccess()) {
            return [
                'allowed' => false,
                'status' => $subscription->status->value,
                'reason' => "Akses fitur dibatasi karena status langganan saat ini: {$subscription->status->label()}. Data Anda tetap tersimpan aman.",
            ];
        }

        if (! $subscription->plan?->hasFeature($feature)) {
            return [
                'allowed' => false,
                'status' => $subscription->status->value,
                'reason' => "Paket {$subscription->plan?->name} belum mencakup fitur '{$feature}'.",
            ];
        }

        return ['allowed' => true, 'status' => $subscription->status->value, 'reason' => null];
    }

    /**
     * Backend usage limit enforcement (e.g., max_websites, max_articles, max_keywords, ai_credits_daily).
     *
     * @return array{allowed: bool, limit: ?int, current: int, remaining: ?int, reason: ?string}
     */
    public function checkUsageLimit(User $user, string $limitColumn, int $currentUsage): array
    {
        $subscription = $this->resolveForUser($user);

        if ($this->mode() === SubscriptionMode::Internal && $subscription === null) {
            return [
                'allowed' => true,
                'limit' => null,
                'current' => $currentUsage,
                'remaining' => null,
                'reason' => null,
            ];
        }

        if ($subscription === null) {
            return [
                'allowed' => false,
                'limit' => 0,
                'current' => $currentUsage,
                'remaining' => 0,
                'reason' => 'Belum ada paket langganan aktif.',
            ];
        }

        if (! $subscription->is_internal_exempt && ! $subscription->status->grantsAccess()) {
            return [
                'allowed' => false,
                'limit' => 0,
                'current' => $currentUsage,
                'remaining' => 0,
                'reason' => "Batas akses diterapkan karena status langganan {$subscription->status->label()}.",
            ];
        }

        $limit = $subscription->effectiveLimit($limitColumn);
        if ($limit === null) {
            return [
                'allowed' => true,
                'limit' => null,
                'current' => $currentUsage,
                'remaining' => null,
                'reason' => null,
            ];
        }

        $remaining = max(0, $limit - $currentUsage);
        $allowed = $currentUsage < $limit;

        return [
            'allowed' => $allowed,
            'limit' => $limit,
            'current' => $currentUsage,
            'remaining' => $remaining,
            'reason' => $allowed ? null : "Batas paket ({$limit}) untuk {$limitColumn} telah tercapai.",
        ];
    }

    /**
     * Assign or update a user's subscription, trial, internal exemption, or status with full audit trail.
     *
     * @param  array<string, int|null>|null  $customLimits
     */
    public function assignSubscription(
        User $targetUser,
        SubscriptionPlan $plan,
        SubscriptionStatus $status,
        User $actor,
        bool $isInternalExempt = false,
        ?int $trialDays = null,
        ?int $durationDays = null,
        ?array $customLimits = null,
        ?string $notes = null,
        ?string $ipAddress = null,
    ): Subscription {
        return DB::transaction(function () use (
            $targetUser,
            $plan,
            $status,
            $actor,
            $isInternalExempt,
            $trialDays,
            $durationDays,
            $customLimits,
            $notes,
            $ipAddress
        ): Subscription {
            $existing = Subscription::query()->where('user_id', $targetUser->id)->latest('id')->first();
            $oldStatus = $existing?->status?->value;
            $oldPlanId = $existing?->subscription_plan_id;

            $now = now();
            $resolvedTrialDays = $trialDays ?? ($plan->trial_days ?: $this->settings->defaultTrialDays());
            $resolvedDurationDays = $durationDays ?? max(1, (int) $plan->duration_days);

            $effectiveStatus = $isInternalExempt ? SubscriptionStatus::Internal : $status;

            $payload = [
                'user_id' => $targetUser->id,
                'subscription_plan_id' => $plan->id,
                'status' => $effectiveStatus,
                'is_internal_exempt' => $isInternalExempt,
                'trial_starts_at' => $effectiveStatus === SubscriptionStatus::Trial ? $now : null,
                'trial_ends_at' => $effectiveStatus === SubscriptionStatus::Trial ? $now->copy()->addDays($resolvedTrialDays) : null,
                'starts_at' => $now,
                'ends_at' => $effectiveStatus === SubscriptionStatus::Active ? $now->copy()->addDays($resolvedDurationDays) : null,
                'custom_limits' => $customLimits,
                'notes' => $notes,
                'assigned_by' => $actor->id,
            ];

            if ($existing !== null) {
                $existing->update($payload);
                $subscription = $existing->fresh(['plan']);
            } else {
                $subscription = Subscription::query()->create($payload)->load('plan');
            }

            SubscriptionHistory::query()->create([
                'subscription_id' => $subscription->id,
                'actor_id' => $actor->id,
                'event' => $existing ? 'subscription.updated' : 'subscription.assigned',
                'old_status' => $oldStatus,
                'new_status' => $effectiveStatus->value,
                'old_plan_id' => $oldPlanId,
                'new_plan_id' => $plan->id,
                'metadata' => [
                    'is_internal_exempt' => $isInternalExempt,
                    'trial_days' => $effectiveStatus === SubscriptionStatus::Trial ? $resolvedTrialDays : null,
                ],
            ]);

            $this->activityLogger->log(
                action: 'admin.subscription_updated',
                actor: $actor,
                subject: $subscription,
                metadata: [
                    'target_user_id' => $targetUser->id,
                    'plan_code' => $plan->code,
                    'status' => $effectiveStatus->value,
                    'is_internal_exempt' => $isInternalExempt,
                ],
                ipAddress: $ipAddress,
            );

            return $subscription;
        });
    }
}
