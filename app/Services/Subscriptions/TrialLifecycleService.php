<?php

namespace App\Services\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\CustomerLead;
use App\Models\KeywordInventoryItem;
use App\Models\SeoIssue;
use App\Models\Subscription;
use App\Models\SubscriptionHistory;
use App\Models\Website;
use App\Services\ActivityLogger;
use App\Services\Email\TransactionalEmailService;
use Illuminate\Support\Facades\DB;

/**
 * Automates the full commercial Trial & Data Retention lifecycle:
 * Trial Active -> Trial Ending Reminders -> Grace Period (Read-Only + Export) -> Deletion Scheduled -> Safe Purge.
 * Guarantees:
 * - Upgrading at any point cancels deletion_scheduled_at and retains 100% of company data.
 * - Never touches Internal/exempt workspaces or other tenants.
 * - Idempotent and transaction-locked (lockForUpdate).
 */
class TrialLifecycleService
{
    public function __construct(
        private readonly SubscriptionSettingsService $settings,
        private readonly CompanyEntitlementService $entitlements,
        private readonly TransactionalEmailService $mailer,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * @return array{transitioned: int, reminders_sent: int, purged_companies: int, dry_run: bool}
     */
    public function processAll(bool $dryRun = false): array
    {
        $transitioned = 0;
        $remindersSent = 0;
        $purgedCompanies = 0;

        $subscriptions = Subscription::query()
            ->with(['company.creator', 'plan'])
            ->where('is_internal_exempt', false)
            ->whereNotNull('company_id')
            ->whereNull('deleted_data_at')
            ->whereHas('company', static fn ($q) => $q->where('is_internal', false))
            ->get();

        foreach ($subscriptions as $subscription) {
            $company = $subscription->company;
            if ($company === null) {
                continue;
            }

            // 1. State transitions (Trial -> GracePeriod -> Expired)
            $beforeStatus = $subscription->status;
            if (! $dryRun) {
                $refreshed = $this->entitlements->resolveForCompany($company);
                if ($refreshed !== null) {
                    $subscription = $refreshed;
                }
            }
            if ($subscription->status !== $beforeStatus) {
                $transitioned++;
                CustomerLead::query()->where('company_id', $company->id)->update(['trial_status' => $subscription->status->value]);
            }

            // 2. Configurable non-spammy lifecycle reminders
            $reminderKey = $this->determineReminderKey($subscription);
            if ($reminderKey !== null && $subscription->last_reminder_key !== $reminderKey) {
                if (! $dryRun) {
                    $this->sendLifecycleReminder($subscription, $reminderKey);
                }
                $remindersSent++;
            }

            // 3. Safe scheduled data purge after grace period AND retention period have both elapsed
            if ($this->isEligibleForScheduledPurge($subscription)) {
                if (! $dryRun && $this->purgeExpiredWorkspaceData($subscription)) {
                    $purgedCompanies++;
                } elseif ($dryRun) {
                    $purgedCompanies++;
                }
            }
        }

        return [
            'transitioned' => $transitioned,
            'reminders_sent' => $remindersSent,
            'purged_companies' => $purgedCompanies,
            'dry_run' => $dryRun,
        ];
    }

    public function isEligibleForScheduledPurge(Subscription $subscription): bool
    {
        if ($subscription->is_internal_exempt || $subscription->deleted_data_at !== null) {
            return false;
        }

        if ($subscription->company === null || $subscription->company->is_internal) {
            return false;
        }

        if ($subscription->status !== SubscriptionStatus::Expired) {
            return false;
        }

        if ($subscription->grace_ends_at !== null && $subscription->grace_ends_at->isFuture()) {
            return false;
        }

        return $subscription->deletion_scheduled_at !== null && $subscription->deletion_scheduled_at->isPast();
    }

    /**
     * Transaction-safe, locked, idempotent operational data purge for a single expired workspace.
     * Re-checks subscription status inside DB lock to prevent race with a concurrent upgrade!
     */
    public function purgeExpiredWorkspaceData(Subscription $subscription): bool
    {
        return DB::transaction(function () use ($subscription): bool {
            $locked = Subscription::query()
                ->with('company')
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null || ! $this->isEligibleForScheduledPurge($locked)) {
                return false;
            }

            $company = $locked->company;
            if ($company === null || $company->is_internal) {
                return false;
            }

            $companyId = $company->id;
            $counts = [
                'seo_issues' => SeoIssue::withTrashed()->where('company_id', $companyId)->forceDelete(),
                'audits' => Audit::withTrashed()->where('company_id', $companyId)->forceDelete(),
                'articles' => Article::withTrashed()->where('company_id', $companyId)->forceDelete(),
                'keywords' => KeywordInventoryItem::query()->where('company_id', $companyId)->delete(),
                'websites' => Website::withTrashed()->where('company_id', $companyId)->forceDelete(),
            ];

            $locked->update([
                'deleted_data_at' => now(),
                'notes' => trim(($locked->notes ? $locked->notes."\n" : '').'Operational data purged per retention policy on '.now()->toDateTimeString()),
            ]);

            $company->update(['status' => 'archived']);

            SubscriptionHistory::query()->create([
                'subscription_id' => $locked->id,
                'actor_id' => null,
                'event' => 'subscription.scheduled_data_purged',
                'old_status' => $locked->status->value,
                'new_status' => $locked->status->value,
                'old_plan_id' => $locked->subscription_plan_id,
                'new_plan_id' => $locked->subscription_plan_id,
                'metadata' => ['company_id' => $companyId, 'purged_counts' => $counts],
            ]);

            $this->activityLogger->log(
                action: 'lifecycle.expired_workspace_data_purged',
                actor: null,
                subject: $company,
                metadata: ['company_id' => $companyId, 'purged_counts' => $counts],
                companyId: $companyId,
                isPlatformEvent: true,
            );

            return true;
        });
    }

    private function determineReminderKey(Subscription $subscription): ?string
    {
        if ($subscription->status === SubscriptionStatus::Trial && $subscription->trial_ends_at !== null) {
            $daysLeft = $subscription->remainingTrialDays();
            if ($daysLeft === 3) {
                return 'trial_ending_3d';
            }
            if ($daysLeft === 1) {
                return 'trial_ending_1d';
            }
        }

        if ($subscription->status === SubscriptionStatus::GracePeriod) {
            return 'grace_period_active';
        }

        if ($subscription->status === SubscriptionStatus::Expired && $subscription->deletion_scheduled_at !== null) {
            $daysToPurge = (int) ceil(now()->diffInSeconds($subscription->deletion_scheduled_at, false) / 86400);
            if ($daysToPurge > 0 && $daysToPurge <= 3) {
                return 'deletion_imminent_3d';
            }
        }

        return null;
    }

    private function sendLifecycleReminder(Subscription $subscription, string $reminderKey): void
    {
        $company = $subscription->company;
        $recipient = $company?->billing_email ?: $company?->creator?->email;
        if (blank($recipient)) {
            return;
        }

        $subjects = [
            'trial_ending_3d' => "Trial {$company->name} berakhir dalam 3 hari",
            'trial_ending_1d' => "Hari terakhir Trial {$company->name} — Upgrade tanpa kehilangan data",
            'grace_period_active' => "Trial {$company->name} berakhir — Masa Tenggang Aktif (Data Aman)",
            'deletion_imminent_3d' => "Pemberitahuan Penghapusan Data Terjadwal {$company->name}",
        ];

        $this->mailer->send(
            recipientEmail: (string) $recipient,
            subject: $subjects[$reminderKey] ?? "Pembaruan Status Langganan {$company->name}",
            templateKey: 'trial_lifecycle_reminder',
            templateData: [
                'heading' => $subjects[$reminderKey] ?? 'Status Langganan SEO TRACKER',
                'intro' => 'Upgrade kapan saja sebelum jadwal penghapusan untuk mempertahankan 100% data website, artikel, audit, dan keyword Anda.',
                'action_label' => 'Kelola Langganan & Upgrade',
                'action_url' => route('company.subscription.index'),
            ],
            user: $company->creator,
            companyId: $company->id,
        );

        $subscription->update([
            'last_reminder_key' => $reminderKey,
            'last_reminder_sent_at' => now(),
        ]);
    }
}
