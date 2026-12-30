<?php

namespace App\Services\Tenancy;

use App\Enums\CompanyRole;
use App\Enums\CompanyVerificationStatus;
use App\Enums\SubscriptionStatus;
use App\Models\AccountRecoveryRequest;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\EmailDeliveryLog;
use App\Models\EmailOtp;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Auth\EmailOtpService;
use App\Services\Email\TransactionalEmailService;
use App\Services\Identity\CompanyIdentityProtectionService;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RuntimeException;

class InternalWorkspaceService
{
    public function __construct(
        private readonly EmailOtpService $otpService,
        private readonly TransactionalEmailService $mailer,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Locate the primary Internal Workspace strictly by stable boolean identity (`is_internal = true`),
     * NEVER relying solely on company name or domain strings.
     */
    public function findPrimaryInternalWorkspace(): ?Company
    {
        return Company::query()
            ->where('is_internal', true)
            ->orderBy('id')
            ->first();
    }

    /**
     * Idempotent provisioning: if an Internal Workspace already exists, returns it without duplicating.
     */
    public function provisionInternalWorkspace(User $masterAdmin, string $name = 'Internal Workspace', ?string $ipAddress = null): Company
    {
        abort_unless($masterAdmin->isMasterAdmin(), 403);

        return DB::transaction(function () use ($masterAdmin, $name, $ipAddress): Company {
            $existing = Company::query()->where('is_internal', true)->lockForUpdate()->orderBy('id')->first();
            if ($existing !== null) {
                return $existing;
            }

            app(SaasCatalogSeeder::class)->run();

            $cleanName = trim($name) !== '' ? trim($name) : 'Internal Workspace';
            $baseSlug = Str::slug($cleanName) ?: 'internal-workspace';
            $slug = $baseSlug;
            $suffix = 1;
            while (Company::withTrashed()->where('slug', $slug)->exists()) {
                $suffix++;
                $slug = $baseSlug.'-'.$suffix;
            }

            $company = Company::query()->create([
                'name' => $cleanName,
                'normalized_name' => CompanyIdentityProtectionService::normalizeCompanyName($cleanName),
                'slug' => $slug,
                'status' => 'active',
                'verification_status' => CompanyVerificationStatus::CompanyVerified,
                'verified_at' => now(),
                'verified_by' => $masterAdmin->id,
                'is_initial_owner_verified_rep' => true,
                'is_internal' => true,
                'billing_email' => $masterAdmin->email,
                'timezone' => (string) config('app.timezone', 'Asia/Jakarta'),
                'onboarding_completed_at' => now(),
                'created_by' => $masterAdmin->id,
            ]);

            CompanyMembership::query()->firstOrCreate(
                ['company_id' => $company->id, 'user_id' => $masterAdmin->id],
                [
                    'role' => CompanyRole::CompanyAdmin,
                    'is_active' => true,
                    'is_initial_workspace_owner' => true,
                    'is_verified_representative' => true,
                    'invited_by' => $masterAdmin->id,
                    'joined_at' => now(),
                ]
            );

            $internalPlan = SubscriptionPlan::query()->where('code', 'internal')->first();
            if ($internalPlan !== null) {
                Subscription::query()->create([
                    'company_id' => $company->id,
                    'user_id' => $masterAdmin->id,
                    'subscription_plan_id' => $internalPlan->id,
                    'status' => SubscriptionStatus::Internal,
                    'billing_cycle' => 'monthly',
                    'is_internal_exempt' => true,
                    'starts_at' => now(),
                    'plan_snapshot' => $this->buildPlanSnapshot($internalPlan),
                    'notes' => 'Provisioned with Internal Workspace',
                    'assigned_by' => $masterAdmin->id,
                ]);
            }

            $this->activityLogger->log(
                action: 'master_admin.internal_workspace_provisioned',
                actor: $masterAdmin,
                subject: $company,
                metadata: ['company_id' => $company->id, 'slug' => $company->slug],
                ipAddress: $ipAddress,
                companyId: $company->id,
                isPlatformEvent: true,
            );

            return $company;
        });
    }

    /**
     * Trigger official single-use HMAC-hashed Password Reset OTP for an internal workspace user.
     * NEVER generates default/plaintext passwords or leaks credentials.
     *
     * @return array{recovery: AccountRecoveryRequest, delivery: EmailDeliveryLog}
     */
    public function sendPasswordResetOtp(
        Company $company,
        User $targetUser,
        User $masterAdmin,
        string $reason,
        ?string $ipAddress = null,
    ): array {
        abort_unless($masterAdmin->isMasterAdmin(), 403);
        $this->assertUserInCompany($company, $targetUser);

        $issued = $this->otpService->issue(
            email: $targetUser->email,
            purpose: EmailOtp::PURPOSE_PASSWORD_RESET,
            user: $targetUser,
            ipAddress: $ipAddress,
        );

        $delivery = $issued['delivery'];
        $succeeded = $delivery->status === TransactionalEmailService::STATUS_SENT_TO_PROVIDER;

        $recovery = AccountRecoveryRequest::query()->create([
            'company_id' => $company->id,
            'target_user_id' => $targetUser->id,
            'initiated_by' => $masterAdmin->id,
            'recovery_type' => AccountRecoveryRequest::TYPE_PASSWORD_RESET_OTP,
            'status' => $succeeded ? AccountRecoveryRequest::STATUS_COMPLETED : AccountRecoveryRequest::STATUS_PENDING_REVIEW,
            'reason' => trim($reason),
            'reviewed_by' => $masterAdmin->id,
            'reviewed_at' => now(),
            'completed_at' => $succeeded ? now() : null,
            'decision_notes' => $succeeded
                ? "OTP pemulihan password diterima provider ({$delivery->provider}) untuk dikirim ke {$targetUser->email}."
                : 'Pengiriman OTP gagal/mode log: '.($delivery->error_message ?: 'Periksa Email Configuration atau gunakan Account Recovery Review.'),
            'ip_address' => $ipAddress,
        ]);

        $this->activityLogger->log(
            action: 'master_admin.password_reset_initiated',
            actor: $masterAdmin,
            subject: $targetUser,
            metadata: [
                'company_id' => $company->id,
                'target_user_id' => $targetUser->id,
                'delivery_status' => $delivery->status,
                'reason' => trim($reason),
            ],
            ipAddress: $ipAddress,
            companyId: $company->id,
            isPlatformEvent: true,
        );

        return ['recovery' => $recovery, 'delivery' => $delivery];
    }

    /**
     * Resend official email verification OTP for an unverified user.
     *
     * @return array{recovery: AccountRecoveryRequest, delivery: EmailDeliveryLog}
     */
    public function resendEmailVerification(
        Company $company,
        User $targetUser,
        User $masterAdmin,
        string $reason,
        ?string $ipAddress = null,
    ): array {
        abort_unless($masterAdmin->isMasterAdmin(), 403);
        $this->assertUserInCompany($company, $targetUser);

        $issued = $this->otpService->issue(
            email: $targetUser->email,
            purpose: EmailOtp::PURPOSE_EMAIL_VERIFICATION,
            user: $targetUser,
            ipAddress: $ipAddress,
        );

        $delivery = $issued['delivery'];
        $succeeded = $delivery->status === TransactionalEmailService::STATUS_SENT_TO_PROVIDER;

        $recovery = AccountRecoveryRequest::query()->create([
            'company_id' => $company->id,
            'target_user_id' => $targetUser->id,
            'initiated_by' => $masterAdmin->id,
            'recovery_type' => AccountRecoveryRequest::TYPE_EMAIL_VERIFICATION_RESEND,
            'status' => $succeeded ? AccountRecoveryRequest::STATUS_COMPLETED : AccountRecoveryRequest::STATUS_PENDING_REVIEW,
            'reason' => trim($reason),
            'reviewed_by' => $masterAdmin->id,
            'reviewed_at' => now(),
            'completed_at' => $succeeded ? now() : null,
            'decision_notes' => $succeeded
                ? "OTP verifikasi email diterima provider ({$delivery->provider})."
                : 'Pengiriman OTP verifikasi gagal/mode log: '.($delivery->error_message ?: 'Periksa Email Configuration.'),
            'ip_address' => $ipAddress,
        ]);

        $this->activityLogger->log(
            action: 'master_admin.verification_resent',
            actor: $masterAdmin,
            subject: $targetUser,
            metadata: ['company_id' => $company->id, 'target_user_id' => $targetUser->id, 'delivery_status' => $delivery->status],
            ipAddress: $ipAddress,
            companyId: $company->id,
            isPlatformEvent: true,
        );

        return ['recovery' => $recovery, 'delivery' => $delivery];
    }

    /**
     * Initiate formal Account Recovery Review (e.g. inaccessible `.local`/legacy email, all admins locked out,
     * account suspended/deactivated). Remains `pending_review` until explicit step-up approval!
     */
    public function initiateRecoveryReview(
        Company $company,
        User $targetUser,
        User $masterAdmin,
        string $recoveryType,
        string $reason,
        ?string $verificationEvidence = null,
        ?string $proposedEmail = null,
        ?string $ipAddress = null,
    ): AccountRecoveryRequest {
        abort_unless($masterAdmin->isMasterAdmin(), 403);
        $this->assertUserInCompany($company, $targetUser);

        $cleanEmail = filled($proposedEmail) ? strtolower(trim((string) $proposedEmail)) : null;
        if ($recoveryType === AccountRecoveryRequest::TYPE_INACCESSIBLE_EMAIL) {
            if ($cleanEmail === null || ! filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Email pemulihan baru yang valid wajib diisi untuk pemulihan email yang tidak dapat diakses.');
            }
            if (User::query()->where('email', $cleanEmail)->where('id', '!=', $targetUser->id)->exists()) {
                throw new RuntimeException("Email {$cleanEmail} sudah digunakan oleh akun lain.");
            }
        }

        $recovery = AccountRecoveryRequest::query()->create([
            'company_id' => $company->id,
            'target_user_id' => $targetUser->id,
            'initiated_by' => $masterAdmin->id,
            'recovery_type' => $recoveryType,
            'status' => AccountRecoveryRequest::STATUS_PENDING_REVIEW,
            'reason' => trim($reason),
            'verification_evidence' => filled($verificationEvidence) ? trim((string) $verificationEvidence) : null,
            'proposed_email' => $cleanEmail,
            'ip_address' => $ipAddress,
        ]);

        $this->activityLogger->log(
            action: 'master_admin.account_recovery_requested',
            actor: $masterAdmin,
            subject: $recovery,
            metadata: [
                'company_id' => $company->id,
                'target_user_id' => $targetUser->id,
                'recovery_type' => $recoveryType,
                'reason' => trim($reason),
            ],
            ipAddress: $ipAddress,
            companyId: $company->id,
            isPlatformEvent: true,
        );

        return $recovery;
    }

    /**
     * Resolve a pending Account Recovery Review after Master Admin step-up verification.
     * NEVER sets plaintext or universal passwords; always routes password creation through official OTP reset!
     */
    public function resolveRecoveryReview(
        AccountRecoveryRequest $recovery,
        User $masterAdmin,
        string $decision,
        string $notes,
        ?string $ipAddress = null,
    ): AccountRecoveryRequest {
        abort_unless($masterAdmin->isMasterAdmin(), 403);

        return DB::transaction(function () use ($recovery, $masterAdmin, $decision, $notes, $ipAddress): AccountRecoveryRequest {
            $locked = AccountRecoveryRequest::query()->lockForUpdate()->findOrFail($recovery->id);
            if ($locked->status !== AccountRecoveryRequest::STATUS_PENDING_REVIEW) {
                throw new RuntimeException('Permintaan pemulihan ini sudah diselesaikan sebelumnya.');
            }

            $targetUser = User::query()->lockForUpdate()->findOrFail($locked->target_user_id);

            if ($decision === 'reject') {
                $locked->update([
                    'status' => AccountRecoveryRequest::STATUS_REJECTED,
                    'reviewed_by' => $masterAdmin->id,
                    'reviewed_at' => now(),
                    'completed_at' => now(),
                    'decision_notes' => trim($notes),
                ]);

                $this->activityLogger->log(
                    action: 'master_admin.account_recovery_rejected',
                    actor: $masterAdmin,
                    subject: $locked,
                    metadata: ['target_user_id' => $targetUser->id, 'notes' => trim($notes)],
                    ipAddress: $ipAddress,
                    companyId: $locked->company_id,
                    isPlatformEvent: true,
                );

                return $locked->fresh();
            }

            $oldEmail = $targetUser->email;

            if ($locked->recovery_type === AccountRecoveryRequest::TYPE_INACCESSIBLE_EMAIL && filled($locked->proposed_email)) {
                if (User::query()->where('email', $locked->proposed_email)->where('id', '!=', $targetUser->id)->exists()) {
                    throw new RuntimeException("Email {$locked->proposed_email} sudah digunakan oleh akun lain.");
                }

                // Update recovery email, force re-verification, and revoke active sessions
                $targetUser->forceFill([
                    'email' => $locked->proposed_email,
                    'email_verified_at' => null,
                    'remember_token' => Str::random(60),
                ])->save();

                if (config('session.driver') === 'database') {
                    DB::table((string) config('session.table', 'sessions'))
                        ->where('user_id', $targetUser->id)
                        ->delete();
                }

                // Dispatch official password-reset OTP to the newly verified email channel (user chooses own new password)
                try {
                    $this->otpService->issue(
                        email: $targetUser->email,
                        purpose: EmailOtp::PURPOSE_PASSWORD_RESET,
                        user: $targetUser,
                        ipAddress: $ipAddress,
                        bypassCooldown: true,
                    );
                } catch (RuntimeException) {
                    // Logged inside delivery logs
                }

                // Notify old email channel if valid format (without leaking sensitive details)
                if (filter_var($oldEmail, FILTER_VALIDATE_EMAIL)) {
                    $this->mailer->send(
                        recipientEmail: $oldEmail,
                        subject: 'Notifikasi Keamanan: Email Pemulihan Akun SEO TRACKER Diperbarui',
                        templateKey: 'security_notification',
                        templateData: [
                            'heading' => 'Perubahan Email Pemulihan Akun',
                            'intro' => "Master Admin telah menyelesaikan Account Recovery Review resmi untuk akun {$targetUser->name}. Sesi login lama telah diakhiri demi keamanan.",
                            'security_note' => 'Jika perubahan ini tidak Anda kenal, segera hubungi pemilik platform SEO TRACKER.',
                        ],
                        user: $targetUser,
                        companyId: $locked->company_id,
                    );
                }
            } elseif (in_array($locked->recovery_type, [AccountRecoveryRequest::TYPE_EMERGENCY_UNLOCK, AccountRecoveryRequest::TYPE_ACCOUNT_REACTIVATION], true)) {
                // Re-activate user & company membership + clear login lockout throttle
                $targetUser->forceFill(['is_active' => true])->save();
                CompanyMembership::query()
                    ->where('company_id', $locked->company_id)
                    ->where('user_id', $targetUser->id)
                    ->update(['is_active' => true]);

                // Ensure at least one active Company Admin exists when performing emergency admin unlock
                if ($locked->recovery_type === AccountRecoveryRequest::TYPE_EMERGENCY_UNLOCK) {
                    $hasActiveAdmin = CompanyMembership::query()
                        ->where('company_id', $locked->company_id)
                        ->where('role', CompanyRole::CompanyAdmin->value)
                        ->where('is_active', true)
                        ->exists();

                    if (! $hasActiveAdmin) {
                        CompanyMembership::query()
                            ->where('company_id', $locked->company_id)
                            ->where('user_id', $targetUser->id)
                            ->update(['role' => CompanyRole::CompanyAdmin]);
                    }
                }

                RateLimiter::clear(Str::transliterate(Str::lower($targetUser->email).'|'.($ipAddress ?? '127.0.0.1')));
            }

            $locked->update([
                'status' => AccountRecoveryRequest::STATUS_COMPLETED,
                'reviewed_by' => $masterAdmin->id,
                'reviewed_at' => now(),
                'completed_at' => now(),
                'decision_notes' => trim($notes),
            ]);

            $this->activityLogger->log(
                action: 'master_admin.account_recovery_completed',
                actor: $masterAdmin,
                subject: $locked,
                metadata: [
                    'company_id' => $locked->company_id,
                    'target_user_id' => $targetUser->id,
                    'recovery_type' => $locked->recovery_type,
                    'notes' => trim($notes),
                ],
                ipAddress: $ipAddress,
                companyId: $locked->company_id,
                isPlatformEvent: true,
            );

            return $locked->fresh();
        });
    }

    /**
     * Build immutable snapshot of plan configuration to preserve existing subscriptions on plan edits.
     *
     * @return array<string, mixed>
     */
    public function buildPlanSnapshot(SubscriptionPlan $plan): array
    {
        return [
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
            'snapshotted_at' => now()->toIso8601String(),
        ];
    }

    private function assertUserInCompany(Company $company, User $targetUser): void
    {
        $isMember = CompanyMembership::query()
            ->where('company_id', $company->id)
            ->where('user_id', $targetUser->id)
            ->exists();

        if (! $isMember && (int) $targetUser->active_company_id !== (int) $company->id) {
            throw new RuntimeException('Pengguna tersebut tidak terdaftar pada Internal Workspace ini.');
        }
    }
}
