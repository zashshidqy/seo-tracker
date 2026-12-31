<?php

namespace App\Services\Subscriptions;

use App\Enums\SubscriptionMode;
use App\Enums\SubscriptionStatus;
use App\Models\AddOn;
use App\Models\Article;
use App\Models\Audit;
use App\Models\Company;
use App\Models\CompanyAddOn;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use App\Models\UsageRecord;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CompanyEntitlementService
{
    public function __construct(
        private readonly SubscriptionSettingsService $settings,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function resolveForCompany(Company $company): ?Subscription
    {
        $subscription = Subscription::query()
            ->with('plan')
            ->where('company_id', $company->id)
            ->latest('id')
            ->first();

        if ($subscription === null) {
            return null;
        }

        if ($subscription->is_internal_exempt || $company->is_internal) {
            return $subscription;
        }

        $now = now();

        if ($subscription->status === SubscriptionStatus::Trial && $subscription->trial_ends_at !== null && $subscription->trial_ends_at->isPast()) {
            $this->transitionToExpiredOrGrace($subscription, 'trial_ended');
            $subscription->refresh();
        } elseif ($subscription->status === SubscriptionStatus::Active && $subscription->ends_at !== null && $subscription->ends_at->isPast()) {
            $this->transitionToExpiredOrGrace($subscription, 'period_ended');
            $subscription->refresh();
        } elseif ($subscription->status === SubscriptionStatus::GracePeriod && $subscription->grace_ends_at !== null && $subscription->grace_ends_at->isPast()) {
            $old = $subscription->status->value;
            $retentionDays = $this->settings->retentionPurgeDays();
            $subscription->update([
                'status' => SubscriptionStatus::Expired,
                'deletion_scheduled_at' => $subscription->deletion_scheduled_at ?? now()->addDays(max(1, $retentionDays - $this->settings->gracePeriodDays())),
            ]);
            SubscriptionHistory::query()->create([
                'subscription_id' => $subscription->id,
                'actor_id' => null,
                'event' => 'subscription.grace_expired',
                'old_status' => $old,
                'new_status' => SubscriptionStatus::Expired->value,
                'old_plan_id' => $subscription->subscription_plan_id,
                'new_plan_id' => $subscription->subscription_plan_id,
            ]);
            $subscription->refresh();
        }

        return $subscription;
    }

    /**
     * Calculate effective limit combining Plan + custom_limits + active Company Add-ons.
     */
    public function effectiveLimit(Company $company, string $limitKey): ?int
    {
        $subscription = $this->resolveForCompany($company);

        if ($company->is_internal && ($subscription === null || $subscription->is_internal_exempt)) {
            $base = $subscription?->effectiveLimit($limitKey);

            return $base;
        }

        if ($subscription === null) {
            if ($this->settings->mode() === SubscriptionMode::Internal) {
                return null;
            }

            return 0;
        }

        $baseLimit = $subscription->effectiveLimit($limitKey);
        if ($baseLimit === null) {
            return null;
        }

        $addOnBonus = CompanyAddOn::query()
            ->with('addOn')
            ->where('company_id', $company->id)
            ->where('status', 'active')
            ->where(static function ($q): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->get()
            ->reduce(static function (int $carry, CompanyAddOn $item) use ($limitKey): int {
                if ($item->addOn === null || $item->addOn->entitlement_key !== $limitKey) {
                    return $carry;
                }

                return $carry + ((int) $item->quantity * (int) ($item->addOn->entitlement_increment ?? 0));
            }, 0);

        return $baseLimit + $addOnBonus;
    }

    /**
     * @return array{allowed: bool, limit: ?int, current: int, remaining: ?int, reason: ?string}
     */
    public function checkLimit(Company $company, string $limitKey, int $currentUsage): array
    {
        if ($company->isSuspended()) {
            return [
                'allowed' => false,
                'limit' => 0,
                'current' => $currentUsage,
                'remaining' => 0,
                'reason' => 'Perusahaan sedang ditangguhkan oleh Master Admin.',
            ];
        }

        $subscription = $this->resolveForCompany($company);

        if ($subscription !== null && ! $subscription->is_internal_exempt && ! $company->is_internal && ! $subscription->status->grantsAccess()) {
            return [
                'allowed' => false,
                'limit' => 0,
                'current' => $currentUsage,
                'remaining' => 0,
                'reason' => "Aksi dibatasi karena status langganan {$subscription->status->label()}. Data perusahaan tetap tersimpan aman.",
            ];
        }

        $limit = $this->effectiveLimit($company, $limitKey);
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
            'reason' => $allowed ? null : "Kuota {$limitKey} ({$limit}) telah tercapai. Upgrade paket atau tambahkan Add-on untuk memperluas kuota.",
        ];
    }

    public function hasFeature(Company $company, string $feature): bool
    {
        if ($company->isSuspended()) {
            return false;
        }

        $subscription = $this->resolveForCompany($company);
        if ($subscription === null) {
            return $this->settings->mode() === SubscriptionMode::Internal || $company->is_internal;
        }

        if ($subscription->is_internal_exempt || $subscription->status === SubscriptionStatus::Internal) {
            return true;
        }

        if (! $subscription->status->grantsAccess()) {
            return false;
        }

        if ($subscription->plan?->hasFeature($feature)) {
            return true;
        }

        return CompanyAddOn::query()
            ->where('company_id', $company->id)
            ->where('status', 'active')
            ->where(static function ($q): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->whereHas('addOn', static fn ($q) => $q->where('entitlement_key', $feature))
            ->exists();
    }

    /**
     * Build accurate usage snapshot for Company Dashboard & Usage screen.
     *
     * @return array<string, array{current: int, limit: ?int, pct: int}>
     */
    public function usageSummary(Company $company): array
    {
        $periodKey = CarbonImmutable::now($company->timezone ?: 'Asia/Jakarta')->format('Y-m');
        $monthStart = CarbonImmutable::now($company->timezone ?: 'Asia/Jakarta')->startOfMonth()->utc();

        $websitesUsed = $company->websites()->count();
        $usersUsed = $company->memberships()->where('is_active', true)->count();
        // Count canonical distinct active articles by normalized_url_hash so URL variations are never double-counted
        $articlesUsed = Article::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->distinct('normalized_url_hash')
            ->count('normalized_url_hash');
        $auditsThisMonth = Audit::query()->where('company_id', $company->id)->where('created_at', '>=', $monthStart)->count();
        $aiCreditsUsed = (int) UsageRecord::query()
            ->where('company_id', $company->id)
            ->where('metric_key', 'ai_credits')
            ->where('period_key', $periodKey)
            ->sum('used_amount');

        $metrics = [
            'websites' => ['current' => $websitesUsed, 'limit' => $this->effectiveLimit($company, 'max_websites')],
            'users' => ['current' => $usersUsed, 'limit' => $this->effectiveLimit($company, 'max_users')],
            'articles' => ['current' => $articlesUsed, 'limit' => $this->effectiveLimit($company, 'max_articles')],
            'audits_monthly' => ['current' => $auditsThisMonth, 'limit' => $this->effectiveLimit($company, 'max_audits_per_month')],
            'ai_credits_monthly' => ['current' => $aiCreditsUsed, 'limit' => $this->effectiveLimit($company, 'ai_credits_monthly')],
        ];

        $result = [];
        foreach ($metrics as $key => $row) {
            $limit = $row['limit'];
            $pct = ($limit !== null && $limit > 0)
                ? min(100, (int) round(($row['current'] / $limit) * 100))
                : 0;
            $result[$key] = [
                'current' => $row['current'],
                'limit' => $limit,
                'pct' => $pct,
            ];
        }

        return $result;
    }

    /**
     * Evaluate downgrade impact without ever deleting company data.
     *
     * @return list<string>
     */
    public function evaluateDowngradeImpacts(Company $company, SubscriptionPlan $targetPlan): array
    {
        $impacts = [];
        $usage = $this->usageSummary($company);

        if ($targetPlan->max_websites !== null && $usage['websites']['current'] > $targetPlan->max_websites) {
            $impacts[] = "Website aktif saat ini ({$usage['websites']['current']}) melebihi batas paket baru ({$targetPlan->max_websites}). Data tidak akan dihapus, namun penambahan website baru akan dibatasi.";
        }

        if ($targetPlan->max_users !== null && $usage['users']['current'] > $targetPlan->max_users) {
            $impacts[] = "Anggota tim aktif saat ini ({$usage['users']['current']}) melebihi batas paket baru ({$targetPlan->max_users}). Undangan anggota baru akan dibatasi sampai jumlah anggota sesuai kuota.";
        }

        return $impacts;
    }

    /**
     * Assign or transition a company's subscription safely (Trial, Active, Internal, Upgrade, Downgrade, Cancel, Suspend).
     *
     * @param  array<string, int|null>|null  $customLimits
     */
    public function assignCompanySubscription(
        Company $company,
        SubscriptionPlan $plan,
        SubscriptionStatus $status,
        User $actor,
        string $billingCycle = 'monthly',
        bool $isInternalExempt = false,
        ?int $trialDays = null,
        ?int $durationDays = null,
        ?array $customLimits = null,
        ?string $notes = null,
        ?string $ipAddress = null,
    ): Subscription {
        return DB::transaction(function () use (
            $company,
            $plan,
            $status,
            $actor,
            $billingCycle,
            $isInternalExempt,
            $trialDays,
            $durationDays,
            $customLimits,
            $notes,
            $ipAddress
        ): Subscription {
            $existing = Subscription::query()->where('company_id', $company->id)->latest('id')->first();
            $oldStatus = $existing?->status?->value;
            $oldPlanId = $existing?->subscription_plan_id;

            $now = now();
            $resolvedTrialDays = $trialDays ?? ($plan->trial_days ?: $this->settings->defaultTrialDays());
            $resolvedDurationDays = $durationDays ?? ($billingCycle === 'annual' ? 365 : max(1, (int) $plan->duration_days));
            $effectiveStatus = ($isInternalExempt || $plan->is_internal_plan) ? SubscriptionStatus::Internal : $status;

            $payload = [
                'company_id' => $company->id,
                'user_id' => $company->created_by ?: $actor->id,
                'subscription_plan_id' => $plan->id,
                'status' => $effectiveStatus,
                'billing_cycle' => in_array($billingCycle, ['monthly', 'annual'], true) ? $billingCycle : 'monthly',
                'is_internal_exempt' => $isInternalExempt || $plan->is_internal_plan,
                'trial_starts_at' => $effectiveStatus === SubscriptionStatus::Trial ? $now : $existing?->trial_starts_at,
                'trial_ends_at' => $effectiveStatus === SubscriptionStatus::Trial ? $now->copy()->addDays($resolvedTrialDays) : null,
                'starts_at' => $now,
                'ends_at' => $effectiveStatus === SubscriptionStatus::Active ? $now->copy()->addDays($resolvedDurationDays) : null,
                'grace_ends_at' => in_array($effectiveStatus, [SubscriptionStatus::Active, SubscriptionStatus::Internal, SubscriptionStatus::Trial], true) ? null : $existing?->grace_ends_at,
                // Upgrading or reactivating ALWAYS cancels any pending scheduled deletion and preserves 100% of company data
                'deletion_scheduled_at' => in_array($effectiveStatus, [SubscriptionStatus::Active, SubscriptionStatus::Internal, SubscriptionStatus::Trial], true) ? null : $existing?->deletion_scheduled_at,
                'cancelled_at' => $effectiveStatus === SubscriptionStatus::Cancelled ? $now : null,
                'suspended_at' => $effectiveStatus === SubscriptionStatus::Suspended ? $now : null,
                'custom_limits' => $customLimits,
                'plan_snapshot' => [
                    'code' => $plan->code,
                    'name' => $plan->name,
                    'price_amount' => $plan->price_amount,
                    'annual_price_amount' => $plan->annual_price_amount,
                    'currency' => $plan->currency,
                    'billing_cycle' => $plan->billing_cycle,
                    'max_websites' => $plan->max_websites,
                    'max_users' => $plan->max_users,
                    'max_articles' => $plan->max_articles,
                    'max_audits_per_month' => $plan->max_audits_per_month,
                    'max_crawls_per_month' => $plan->max_crawls_per_month,
                    'ai_credits_monthly' => $plan->ai_credits_monthly,
                    'history_retention_days' => $plan->history_retention_days,
                    'features' => $plan->features ?? [],
                    'snapshotted_at' => $now->toIso8601String(),
                ],
                'notes' => $notes,
                'assigned_by' => $actor->id,
            ];

            if ($existing !== null) {
                $existing->update($payload);
                $subscription = $existing->fresh(['plan']);
            } else {
                $subscription = Subscription::query()->create($payload)->load('plan');
            }

            if ($effectiveStatus === SubscriptionStatus::Trial) {
                $company->update(['status' => 'trial']);
            } elseif (in_array($effectiveStatus, [SubscriptionStatus::Active, SubscriptionStatus::Internal], true)) {
                $company->update(['status' => 'active', 'is_internal' => $company->is_internal || $effectiveStatus === SubscriptionStatus::Internal]);
            }

            SubscriptionHistory::query()->create([
                'subscription_id' => $subscription->id,
                'actor_id' => $actor->id,
                'event' => $existing ? 'company.subscription.updated' : 'company.subscription.assigned',
                'old_status' => $oldStatus,
                'new_status' => $effectiveStatus->value,
                'old_plan_id' => $oldPlanId,
                'new_plan_id' => $plan->id,
                'metadata' => [
                    'company_id' => $company->id,
                    'billing_cycle' => $payload['billing_cycle'],
                    'is_internal_exempt' => $payload['is_internal_exempt'],
                ],
            ]);

            $this->activityLogger->log(
                action: 'master_admin.company_subscription_updated',
                actor: $actor,
                subject: $subscription,
                metadata: [
                    'company_id' => $company->id,
                    'company_name' => $company->name,
                    'plan_code' => $plan->code,
                    'status' => $effectiveStatus->value,
                    'billing_cycle' => $payload['billing_cycle'],
                ],
                ipAddress: $ipAddress,
                companyId: $company->id,
                isPlatformEvent: true,
            );

            return $subscription;
        });
    }

    public function assignAddOn(
        Company $company,
        AddOn $addOn,
        int $quantity,
        User $actor,
        ?int $durationDays = 30,
        ?string $notes = null,
        ?string $ipAddress = null,
    ): CompanyAddOn {
        $subscription = $this->resolveForCompany($company);
        $now = now();

        $companyAddOn = CompanyAddOn::query()->create([
            'company_id' => $company->id,
            'subscription_id' => $subscription?->id,
            'add_on_id' => $addOn->id,
            'quantity' => max(1, $quantity),
            'status' => 'active',
            'starts_at' => $now,
            'ends_at' => $durationDays !== null ? $now->copy()->addDays($durationDays) : null,
            'assigned_by' => $actor->id,
            'notes' => $notes,
        ]);

        $this->activityLogger->log(
            action: 'master_admin.company_addon_assigned',
            actor: $actor,
            subject: $companyAddOn,
            metadata: [
                'company_id' => $company->id,
                'add_on_code' => $addOn->code,
                'quantity' => $companyAddOn->quantity,
            ],
            ipAddress: $ipAddress,
            companyId: $company->id,
            isPlatformEvent: true,
        );

        return $companyAddOn;
    }

    /**
     * Record a validated manual invoice + verified payment (NEVER fabricates fake revenue).
     */
    public function recordManualPayment(
        Company $company,
        int $amount,
        string $billingCycle,
        User $actor,
        ?string $providerReference = null,
        ?string $notes = null,
        ?string $ipAddress = null,
    ): Payment {
        return DB::transaction(function () use ($company, $amount, $billingCycle, $actor, $providerReference, $notes, $ipAddress): Payment {
            $subscription = $this->resolveForCompany($company);
            $now = now();

            $invoice = Invoice::query()->create([
                'invoice_number' => 'INV-'.$now->format('Ymd').'-'.strtoupper(Str::random(6)),
                'company_id' => $company->id,
                'subscription_id' => $subscription?->id,
                'status' => 'paid',
                'currency' => 'IDR',
                'subtotal_amount' => max(0, $amount),
                'discount_amount' => 0,
                'total_amount' => max(0, $amount),
                'billing_cycle' => $billingCycle,
                'due_at' => $now,
                'paid_at' => $now,
                'metadata' => ['notes' => $notes],
                'created_by' => $actor->id,
            ]);

            $payment = Payment::query()->create([
                'invoice_id' => $invoice->id,
                'company_id' => $company->id,
                'provider' => 'manual',
                'provider_reference' => $providerReference,
                'idempotency_key' => 'manual-'.Str::uuid()->toString(),
                'status' => 'verified',
                'amount' => max(0, $amount),
                'currency' => 'IDR',
                'paid_at' => $now,
                'verified_by' => $actor->id,
                'metadata' => ['notes' => $notes],
            ]);

            $this->activityLogger->log(
                action: 'master_admin.manual_payment_verified',
                actor: $actor,
                subject: $payment,
                metadata: [
                    'company_id' => $company->id,
                    'invoice_number' => $invoice->invoice_number,
                    'amount' => $payment->amount,
                    'currency' => $payment->currency,
                ],
                ipAddress: $ipAddress,
                companyId: $company->id,
                isPlatformEvent: true,
            );

            return $payment;
        });
    }

    /**
     * Backend-computed subscription & trial status summary for the workspace sidebar.
     * Countdown and expiry are strictly server-derived (never frontend timer controlled).
     *
     * @return array{
     *     has_subscription: bool,
     *     status_label: string,
     *     status_variant: string,
     *     plan_name: string,
     *     is_trial: bool,
     *     is_grace: bool,
     *     is_expired: bool,
     *     is_internal: bool,
     *     remaining_days: ?int,
     *     articles_used: int,
     *     articles_limit: ?int,
     *     can_upgrade: bool,
     *     deletion_scheduled_label: ?string
     * }
     */
    public function sidebarSubscriptionSummary(Company $company, User $user): array
    {
        $subscription = $this->resolveForCompany($company);
        $usage = $this->usageSummary($company);
        $canUpgrade = $user->isAdmin() || $user->isCompanyAdmin($company);

        if ($subscription === null) {
            return [
                'has_subscription' => false,
                'status_label' => $company->is_internal ? 'INTERNAL' : 'BELUM AKTIF',
                'status_variant' => $company->is_internal ? 'info' : 'warning',
                'plan_name' => $company->is_internal ? 'Internal Plan' : 'Belum Memilih Paket',
                'is_trial' => false,
                'is_grace' => false,
                'is_expired' => false,
                'is_internal' => $company->is_internal,
                'remaining_days' => null,
                'articles_used' => $usage['articles']['current'],
                'articles_limit' => $usage['articles']['limit'],
                'can_upgrade' => $canUpgrade && ! $company->is_internal,
                'deletion_scheduled_label' => null,
            ];
        }

        $isInternal = $subscription->is_internal_exempt || $subscription->status === SubscriptionStatus::Internal || $company->is_internal;
        $isTrial = $subscription->status === SubscriptionStatus::Trial;
        $isGrace = $subscription->status === SubscriptionStatus::GracePeriod;
        $isExpired = $subscription->status === SubscriptionStatus::Expired;

        $remainingDays = match (true) {
            $isTrial => $subscription->remainingTrialDays(),
            $isGrace && $subscription->grace_ends_at !== null => max(0, (int) ceil(now()->diffInSeconds($subscription->grace_ends_at, false) / 86400)),
            default => null,
        };

        $tz = $company->timezone ?: config('app.timezone', 'Asia/Jakarta');

        return [
            'has_subscription' => true,
            'status_label' => match (true) {
                $isInternal => 'INTERNAL',
                $isTrial => 'TRIAL',
                $isGrace => 'GRACE PERIOD',
                $isExpired => 'EXPIRED',
                default => strtoupper($subscription->status->label()),
            },
            'status_variant' => match (true) {
                $isInternal => 'info',
                $isTrial => ($remainingDays !== null && $remainingDays <= 2) ? 'warning' : 'primary',
                $isGrace => 'warning',
                $isExpired => 'fail',
                default => 'pass',
            },
            'plan_name' => (string) ($subscription->plan?->name ?? 'Paket Aktif'),
            'is_trial' => $isTrial,
            'is_grace' => $isGrace,
            'is_expired' => $isExpired,
            'is_internal' => $isInternal,
            'remaining_days' => $remainingDays,
            'articles_used' => $usage['articles']['current'],
            'articles_limit' => $usage['articles']['limit'],
            'can_upgrade' => $canUpgrade && ! $isInternal,
            'deletion_scheduled_label' => $subscription->deletion_scheduled_at?->timezone($tz)->format('d M Y'),
        ];
    }

    private function transitionToExpiredOrGrace(Subscription $subscription, string $reason): void
    {
        $oldStatus = $subscription->status->value;
        $graceDays = $this->settings->gracePeriodDays();
        $retentionDays = $this->settings->retentionPurgeDays();

        if ($graceDays > 0 && in_array($subscription->status, [SubscriptionStatus::Trial, SubscriptionStatus::Active], true)) {
            $subscription->update([
                'status' => SubscriptionStatus::GracePeriod,
                'grace_ends_at' => now()->addDays($graceDays),
                'deletion_scheduled_at' => now()->addDays(max($graceDays + 1, $retentionDays)),
            ]);
            $newStatus = SubscriptionStatus::GracePeriod->value;
        } else {
            $subscription->update([
                'status' => SubscriptionStatus::Expired,
                'deletion_scheduled_at' => $subscription->deletion_scheduled_at ?? now()->addDays($retentionDays),
            ]);
            $newStatus = SubscriptionStatus::Expired->value;
        }

        SubscriptionHistory::query()->create([
            'subscription_id' => $subscription->id,
            'actor_id' => null,
            'event' => 'subscription.'.$reason,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'old_plan_id' => $subscription->subscription_plan_id,
            'new_plan_id' => $subscription->subscription_plan_id,
            'metadata' => ['reason' => $reason],
        ]);
    }
}
