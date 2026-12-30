<?php

namespace App\Services\Identity;

use App\Enums\ClaimStatus;
use App\Enums\ClaimType;
use App\Enums\CompanyVerificationStatus;
use App\Models\Company;
use App\Models\CompanyClaimAuditLog;
use App\Models\CompanyMembership;
use App\Models\CompanyVerificationClaim;
use App\Models\GscConnection;
use App\Models\User;
use App\Models\Website;
use App\Services\ActivityLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CompanyIdentityProtectionService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Normalize PT / company name for non-blocking duplicate detection (strips punctuation & extra spaces).
     */
    public static function normalizeCompanyName(string $name): string
    {
        $clean = strtolower(trim($name));
        $clean = preg_replace('/[^a-z0-9\s]/', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Non-leaking duplicate check: returns ONLY boolean, NEVER leaks another tenant's ID, email, users, or data.
     */
    public function hasPossibleDuplicateCompanyName(string $name, ?int $excludeCompanyId = null): bool
    {
        $normalized = self::normalizeCompanyName($name);
        if ($normalized === '') {
            return false;
        }

        return Company::query()
            ->when($excludeCompanyId !== null, fn ($q) => $q->where('id', '!=', $excludeCompanyId))
            ->where(function ($q) use ($normalized, $name): void {
                $q->where('normalized_name', $normalized)
                    ->orWhereRaw('LOWER(name) = ?', [strtolower(trim($name))]);
            })
            ->exists();
    }

    /**
     * Non-leaking domain ownership check for customer registration/website onboarding.
     *
     * @return array{status: string, message: ?string}
     */
    public function checkDomainConflict(string $domain, ?Company $currentCompany = null): array
    {
        $cleanDomain = strtolower(trim($domain));
        $existing = Website::withTrashed()->where('domain', $cleanDomain)->first();

        if ($existing === null) {
            return ['status' => 'available', 'message' => null];
        }

        if ($currentCompany !== null && (int) $existing->company_id === (int) $currentCompany->id) {
            return [
                'status' => 'owned_by_current_company',
                'message' => "Domain {$cleanDomain} sudah terdaftar pada workspace perusahaan Anda.",
            ];
        }

        // Security: NEVER reveal which company or user holds the domain, and NEVER auto-transfer!
        return [
            'status' => 'claimed_by_another_tenant',
            'message' => "Domain {$cleanDomain} saat ini sudah terdaftar pada workspace lain. Kepemilikan tidak dipindahkan secara otomatis. Ajukan Klaim Kepemilikan Website atau Permintaan Akses agar tim Master Admin melakukan peninjauan.",
        ];
    }

    /**
     * Submit a company verification, duplicate-name dispute, website ownership claim, or access request.
     * Backend resolves internal targets strictly from DB — NEVER trusts frontend company_id or verification_status.
     *
     * @param  array<string, mixed>  $data
     */
    public function submitClaim(
        User $requester,
        ?Company $requesterCompany,
        ClaimType $claimType,
        array $data,
        ?UploadedFile $evidenceDocument = null,
        ?string $ipAddress = null,
    ): CompanyVerificationClaim {
        $claimedCompanyName = trim((string) ($data['claimed_company_name'] ?? $requesterCompany?->name ?? ''));
        if ($claimedCompanyName === '') {
            throw new RuntimeException('Nama perusahaan wajib diisi.');
        }

        $claimedDomain = filled($data['claimed_domain'] ?? null)
            ? strtolower(trim((string) preg_replace('#^https?://#i', '', (string) $data['claimed_domain'])))
            : null;
        if ($claimedDomain !== null) {
            $claimedDomain = rtrim(explode('/', $claimedDomain)[0], '.');
        }

        // Prevent duplicate open claim spam by the same requester for the same type & target
        $existingOpen = CompanyVerificationClaim::query()
            ->where('requester_user_id', $requester->id)
            ->where('claim_type', $claimType->value)
            ->whereIn('status', [ClaimStatus::Pending->value, ClaimStatus::NeedsMoreEvidence->value])
            ->when($claimedDomain !== null, fn ($q) => $q->where('claimed_domain', $claimedDomain))
            ->when($claimedDomain === null && $requesterCompany !== null, fn ($q) => $q->where('requester_company_id', $requesterCompany->id))
            ->exists();

        if ($existingOpen) {
            throw new RuntimeException('Anda masih memiliki pengajuan serupa yang sedang dalam peninjauan. Tunggu keputusan Master Admin.');
        }

        // Resolve internal target references strictly on backend (NEVER exposed to requester!)
        $targetWebsite = null;
        $targetCompany = null;

        if ($claimedDomain !== null && in_array($claimType, [ClaimType::WebsiteClaim, ClaimType::AccessRequest], true)) {
            $targetWebsite = Website::withTrashed()->where('domain', $claimedDomain)->first();
            if ($claimType === ClaimType::WebsiteClaim && $targetWebsite === null) {
                throw new RuntimeException("Domain {$claimedDomain} belum terdaftar pada workspace lain sehingga tidak perlu klaim sengketa — Anda dapat langsung menambahkannya di menu Websites.");
            }
            if ($targetWebsite !== null && $requesterCompany !== null && (int) $targetWebsite->company_id === (int) $requesterCompany->id) {
                throw new RuntimeException("Domain {$claimedDomain} sudah berada di bawah workspace perusahaan Anda.");
            }
            $targetCompany = $targetWebsite?->company;
        }

        $duplicateDetected = $this->hasPossibleDuplicateCompanyName($claimedCompanyName, $requesterCompany?->id);
        if ($targetCompany === null && $duplicateDetected && in_array($claimType, [ClaimType::CompanyDispute, ClaimType::AccessRequest, ClaimType::CompanyVerification], true)) {
            $normalized = self::normalizeCompanyName($claimedCompanyName);
            $targetCompany = Company::query()
                ->when($requesterCompany !== null, fn ($q) => $q->where('id', '!=', $requesterCompany->id))
                ->where(function ($q) use ($normalized, $claimedCompanyName): void {
                    $q->where('normalized_name', $normalized)
                        ->orWhereRaw('LOWER(name) = ?', [strtolower($claimedCompanyName)]);
                })
                ->orderBy('id')
                ->first();
        }

        // Check email domain alignment (informational signal for Master Admin, NEVER auto-approves!)
        $emailDomain = str_contains($requester->email, '@') ? strtolower(explode('@', $requester->email, 2)[1]) : '';
        $emailDomainMatches = $claimedDomain !== null && $emailDomain !== '' && ($emailDomain === $claimedDomain || str_ends_with($claimedDomain, '.'.$emailDomain));

        // Check whether requester's own company already has a technically verified website
        $websiteTechVerified = $requesterCompany !== null
            && $requesterCompany->websites()->where('verification_status', 'verified')->exists();

        // Store sensitive legal proof document strictly on private local disk (NEVER public!)
        $docPath = null;
        if ($evidenceDocument !== null) {
            $ext = strtolower($evidenceDocument->getClientOriginalExtension() ?: 'pdf');
            $filename = 'claim-'.now()->format('YmdHis').'-'.Str::random(12).'.'.$ext;
            $docPath = $evidenceDocument->storeAs('company-verification-docs', $filename, 'local');
        }

        $rawIdentifier = trim((string) ($data['legal_identifier'] ?? ''));
        $maskedIdentifier = $rawIdentifier !== '' ? self::maskLegalIdentifier($rawIdentifier) : null;

        return DB::transaction(function () use (
            $requester,
            $requesterCompany,
            $targetCompany,
            $targetWebsite,
            $claimType,
            $claimedCompanyName,
            $claimedDomain,
            $data,
            $maskedIdentifier,
            $rawIdentifier,
            $docPath,
            $emailDomainMatches,
            $websiteTechVerified,
            $duplicateDetected,
            $ipAddress
        ): CompanyVerificationClaim {
            $claim = CompanyVerificationClaim::query()->create([
                'claim_type' => $claimType,
                'status' => ClaimStatus::Pending,
                'requester_user_id' => $requester->id,
                'requester_company_id' => $requesterCompany?->id,
                'target_company_id' => $targetCompany?->id,
                'target_website_id' => $targetWebsite?->id,
                'claimed_company_name' => $claimedCompanyName,
                'claimed_domain' => $claimedDomain,
                'legal_entity_name' => filled($data['legal_entity_name'] ?? null) ? trim((string) $data['legal_entity_name']) : null,
                'legal_identifier_type' => filled($data['legal_identifier_type'] ?? null) ? (string) $data['legal_identifier_type'] : null,
                'legal_identifier_masked' => $maskedIdentifier,
                'evidence_summary' => trim((string) ($data['evidence_summary'] ?? '')),
                'evidence_document_path' => $docPath ?: null,
                'requester_email_domain_matches' => $emailDomainMatches,
                'website_technical_verified' => $websiteTechVerified,
                'duplicate_detected' => $duplicateDetected,
            ]);

            // Update requester's own company status to CompanyVerificationPending when submitting company verification
            if ($requesterCompany !== null
                && in_array($claimType, [ClaimType::CompanyVerification, ClaimType::CompanyDispute], true)
                && ! $requesterCompany->isLegallyVerified()
                && ! $requesterCompany->isSuspended()
            ) {
                $updates = ['verification_status' => CompanyVerificationStatus::CompanyVerificationPending];
                if (filled($data['legal_entity_name'] ?? null)) {
                    $updates['legal_name'] = trim((string) $data['legal_entity_name']);
                }
                if ($rawIdentifier !== '') {
                    $updates['legal_identifier_hash'] = hash_hmac('sha256', strtolower($rawIdentifier), (string) config('app.key'));
                }
                $requesterCompany->update($updates);
            }

            CompanyClaimAuditLog::query()->create([
                'claim_id' => $claim->id,
                'actor_id' => $requester->id,
                'action' => 'submitted',
                'previous_status' => null,
                'new_status' => ClaimStatus::Pending->value,
                'reason' => "Pengajuan {$claimType->label()} dikirim untuk peninjauan Master Admin.",
                'metadata' => [
                    'claim_type' => $claimType->value,
                    'duplicate_detected' => $duplicateDetected,
                    'has_document' => $docPath !== null,
                ],
                'ip_address' => $ipAddress,
            ]);

            $this->activityLogger->log(
                action: 'company.verification_claim_submitted',
                actor: $requester,
                subject: $claim,
                metadata: [
                    'claim_id' => $claim->id,
                    'claim_type' => $claimType->value,
                    'duplicate_detected' => $duplicateDetected,
                ],
                ipAddress: $ipAddress,
                companyId: $requesterCompany?->id,
                isPlatformEvent: true,
            );

            return $claim;
        });
    }

    /**
     * Master Admin: request additional proof from the requester.
     */
    public function requestAdditionalEvidence(
        CompanyVerificationClaim $claim,
        User $masterAdmin,
        string $reason,
        ?string $ipAddress = null,
    ): CompanyVerificationClaim {
        abort_unless($masterAdmin->isMasterAdmin(), 403);

        return DB::transaction(function () use ($claim, $masterAdmin, $reason, $ipAddress): CompanyVerificationClaim {
            $locked = CompanyVerificationClaim::query()->lockForUpdate()->findOrFail($claim->id);
            $prevStatus = $locked->status->value;

            $locked->update([
                'status' => ClaimStatus::NeedsMoreEvidence,
                'additional_evidence_requested_note' => trim($reason),
                'review_notes' => trim($reason),
                'reviewed_by' => $masterAdmin->id,
                'reviewed_at' => now(),
            ]);

            $this->logMasterDecision($locked, $masterAdmin, 'evidence_requested', $prevStatus, ClaimStatus::NeedsMoreEvidence->value, $reason, $ipAddress);

            return $locked->fresh();
        });
    }

    /**
     * Master Admin: approve company verification or dispute claim (sets CompanyVerified & Verified Representative).
     */
    public function approveClaim(
        CompanyVerificationClaim $claim,
        User $masterAdmin,
        string $reason,
        ?string $ipAddress = null,
    ): CompanyVerificationClaim {
        abort_unless($masterAdmin->isMasterAdmin(), 403);

        return DB::transaction(function () use ($claim, $masterAdmin, $reason, $ipAddress): CompanyVerificationClaim {
            $locked = CompanyVerificationClaim::query()->lockForUpdate()->findOrFail($claim->id);
            $prevStatus = $locked->status->value;

            $locked->update([
                'status' => ClaimStatus::Approved,
                'review_notes' => trim($reason),
                'reviewed_by' => $masterAdmin->id,
                'reviewed_at' => now(),
                'resolved_at' => now(),
            ]);

            if ($locked->requester_company_id !== null) {
                $company = Company::query()->lockForUpdate()->find($locked->requester_company_id);
                if ($company !== null) {
                    $company->update([
                        'verification_status' => CompanyVerificationStatus::CompanyVerified,
                        'verified_at' => now(),
                        'verified_by' => $masterAdmin->id,
                        'is_initial_owner_verified_rep' => true,
                        'legal_name' => $locked->legal_entity_name ?: $company->legal_name,
                    ]);

                    CompanyMembership::query()
                        ->where('company_id', $company->id)
                        ->where('user_id', $locked->requester_user_id)
                        ->update(['is_verified_representative' => true]);
                }
            }

            $this->logMasterDecision($locked, $masterAdmin, 'approved', $prevStatus, ClaimStatus::Approved->value, $reason, $ipAddress);

            return $locked->fresh();
        });
    }

    /**
     * Master Admin: reject claim cleanly without deleting tenant data.
     */
    public function rejectClaim(
        CompanyVerificationClaim $claim,
        User $masterAdmin,
        string $reason,
        ?string $ipAddress = null,
    ): CompanyVerificationClaim {
        abort_unless($masterAdmin->isMasterAdmin(), 403);

        return DB::transaction(function () use ($claim, $masterAdmin, $reason, $ipAddress): CompanyVerificationClaim {
            $locked = CompanyVerificationClaim::query()->lockForUpdate()->findOrFail($claim->id);
            $prevStatus = $locked->status->value;

            $locked->update([
                'status' => ClaimStatus::Rejected,
                'review_notes' => trim($reason),
                'reviewed_by' => $masterAdmin->id,
                'reviewed_at' => now(),
                'resolved_at' => now(),
            ]);

            if ($locked->requester_company_id !== null && in_array($locked->claim_type, [ClaimType::CompanyVerification, ClaimType::CompanyDispute], true)) {
                $company = Company::query()->lockForUpdate()->find($locked->requester_company_id);
                if ($company !== null && $company->verification_status === CompanyVerificationStatus::CompanyVerificationPending) {
                    $company->update(['verification_status' => CompanyVerificationStatus::Rejected]);
                }
            }

            $this->logMasterDecision($locked, $masterAdmin, 'rejected', $prevStatus, ClaimStatus::Rejected->value, $reason, $ipAddress);

            return $locked->fresh();
        });
    }

    /**
     * Master Admin: suspend a policy-violating / squatting workspace with full audit trail.
     */
    public function suspendViolatingWorkspace(
        CompanyVerificationClaim $claim,
        Company $violatingCompany,
        User $masterAdmin,
        string $reason,
        ?string $ipAddress = null,
    ): Company {
        abort_unless($masterAdmin->isMasterAdmin(), 403);

        return DB::transaction(function () use ($claim, $violatingCompany, $masterAdmin, $reason, $ipAddress): Company {
            $lockedCompany = Company::query()->lockForUpdate()->findOrFail($violatingCompany->id);
            $prevCompanyStatus = $lockedCompany->status;

            $lockedCompany->update([
                'status' => 'suspended',
                'verification_status' => CompanyVerificationStatus::Suspended,
                'suspended_at' => now(),
                'suspension_reason' => trim($reason),
            ]);

            $this->logMasterDecision(
                $claim,
                $masterAdmin,
                'workspace_suspended',
                $prevCompanyStatus,
                'suspended',
                $reason,
                $ipAddress,
                ['suspended_company_id' => $lockedCompany->id]
            );

            return $lockedCompany->fresh();
        });
    }

    /**
     * Section 8 — Transaction-safe Website Ownership Transfer (Master Admin ONLY):
     * - Verifies recipient company strictly matches claim requester company.
     * - Does NOT mix users between companies.
     * - Does NOT transfer subscriptions automatically.
     * - Does NOT delete or expose previous tenant's historical articles/audits/issues.
     * - Disconnects previous tenant's GSC connection & user pivots so zero credentials/data leak.
     */
    public function transferWebsiteOwnership(
        CompanyVerificationClaim $claim,
        Company $recipientCompany,
        User $masterAdmin,
        string $reason,
        ?string $ipAddress = null,
    ): Website {
        abort_unless($masterAdmin->isMasterAdmin(), 403);

        return DB::transaction(function () use ($claim, $recipientCompany, $masterAdmin, $reason, $ipAddress): Website {
            $lockedClaim = CompanyVerificationClaim::query()->lockForUpdate()->findOrFail($claim->id);

            if ($lockedClaim->claim_type !== ClaimType::WebsiteClaim) {
                throw new RuntimeException('Ownership transfer hanya berlaku untuk klaim bertipe Website Claim.');
            }

            if ($lockedClaim->target_website_id === null) {
                throw new RuntimeException('Website target tidak ditemukan pada klaim ini.');
            }

            if ((int) $lockedClaim->requester_company_id !== (int) $recipientCompany->id) {
                throw new RuntimeException('Perusahaan penerima tidak sesuai dengan perusahaan pemohon klaim.');
            }

            $website = Website::withTrashed()->lockForUpdate()->findOrFail($lockedClaim->target_website_id);
            $previousCompanyId = $website->company_id;
            $prevClaimStatus = $lockedClaim->status->value;

            if ((int) $previousCompanyId === (int) $recipientCompany->id) {
                throw new RuntimeException('Website sudah berada pada perusahaan penerima.');
            }

            // Detach previous tenant's website user pivots & GSC mapping so ZERO credentials or users leak!
            $website->users()->detach();
            GscConnection::query()->where('website_id', $website->id)->update(['website_id' => null]);

            // Transfer website record ONLY — historical articles/audits/issues stay isolated on previousCompanyId!
            $website->forceFill([
                'company_id' => $recipientCompany->id,
                'deleted_at' => null,
                'gsc_property_url' => null,
                'gsc_auth_mode' => null,
                'gsc_connection_status' => 'disconnected',
                'gsc_connected_at' => null,
                'gsc_last_error' => null,
            ])->save();

            // Attach ONLY the verified requester user as owner on the transferred website
            $website->users()->syncWithoutDetaching([$lockedClaim->requester_user_id => ['access_role' => 'owner']]);

            $lockedClaim->update([
                'status' => ClaimStatus::Transferred,
                'review_notes' => trim($reason),
                'reviewed_by' => $masterAdmin->id,
                'reviewed_at' => now(),
                'resolved_at' => now(),
            ]);

            $this->logMasterDecision(
                $lockedClaim,
                $masterAdmin,
                'ownership_transferred',
                $prevClaimStatus,
                ClaimStatus::Transferred->value,
                $reason,
                $ipAddress,
                [
                    'website_id' => $website->id,
                    'domain' => $website->domain,
                    'from_company_id' => $previousCompanyId,
                    'to_company_id' => $recipientCompany->id,
                    'subscriptions_transferred' => false,
                    'users_mixed' => false,
                    'historical_data_deleted' => false,
                ]
            );

            return $website->fresh();
        });
    }

    /**
     * Audit log whenever Master Admin accesses/downloads a company verification document.
     */
    public function recordDocumentAccess(CompanyVerificationClaim $claim, User $masterAdmin, ?string $ipAddress = null): void
    {
        abort_unless($masterAdmin->isMasterAdmin(), 403);

        $this->logMasterDecision(
            $claim,
            $masterAdmin,
            'evidence_viewed',
            $claim->status->value,
            $claim->status->value,
            'Master Admin mengakses dokumen bukti verifikasi untuk peninjauan klaim.',
            $ipAddress,
        );
    }

    public static function maskLegalIdentifier(string $raw): string
    {
        $clean = preg_replace('/\s+/', '', $raw) ?? $raw;
        $len = strlen($clean);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', max(4, $len - 4)).substr($clean, -4);
    }

    /**
     * @param  array<string, mixed>  $extraMeta
     */
    private function logMasterDecision(
        CompanyVerificationClaim $claim,
        User $masterAdmin,
        string $action,
        ?string $previousStatus,
        ?string $newStatus,
        string $reason,
        ?string $ipAddress,
        array $extraMeta = [],
    ): void {
        CompanyClaimAuditLog::query()->create([
            'claim_id' => $claim->id,
            'actor_id' => $masterAdmin->id,
            'action' => $action,
            'previous_status' => $previousStatus,
            'new_status' => $newStatus,
            'reason' => trim($reason),
            'metadata' => $extraMeta !== [] ? $extraMeta : null,
            'ip_address' => $ipAddress,
        ]);

        $this->activityLogger->log(
            action: 'master_admin.claim_'.$action,
            actor: $masterAdmin,
            subject: $claim,
            metadata: array_merge([
                'claim_id' => $claim->id,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'reason' => trim($reason),
            ], $extraMeta),
            ipAddress: $ipAddress,
            companyId: $claim->requester_company_id,
            isPlatformEvent: true,
        );
    }
}
