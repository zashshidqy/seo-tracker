<?php

namespace App\Services\Tenancy;

use App\Enums\CompanyRole;
use App\Enums\CompanyVerificationStatus;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Identity\CompanyIdentityProtectionService;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TenantContextService
{
    public const SESSION_KEY = 'active_company_id';

    public const SUPPORT_COMPANY_SESSION_KEY = 'master_support_company_id';

    public const SUPPORT_REASON_SESSION_KEY = 'master_support_reason';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Return active Controlled Support Mode metadata when a Master Admin is inspecting a tenant.
     *
     * @return array{company: Company, reason: string}|null
     */
    public function supportContext(?User $user, ?Request $request = null): ?array
    {
        if ($user === null || ! $user->isMasterAdmin() || $request === null || ! $request->hasSession()) {
            return null;
        }

        $companyId = $request->session()->get(self::SUPPORT_COMPANY_SESSION_KEY);
        if (! is_numeric($companyId) || (int) $companyId <= 0) {
            return null;
        }

        $company = Company::query()->find((int) $companyId);
        if ($company === null) {
            $request->session()->forget([self::SUPPORT_COMPANY_SESSION_KEY, self::SUPPORT_REASON_SESSION_KEY]);

            return null;
        }

        return [
            'company' => $company,
            'reason' => (string) $request->session()->get(self::SUPPORT_REASON_SESSION_KEY, 'Support'),
        ];
    }

    public function enterSupportMode(User $masterAdmin, Company $company, string $reason, Request $request): void
    {
        abort_unless($masterAdmin->isMasterAdmin(), 403);

        $cleanReason = trim($reason);
        $request->session()->put(self::SUPPORT_COMPANY_SESSION_KEY, $company->id);
        $request->session()->put(self::SUPPORT_REASON_SESSION_KEY, $cleanReason);
        $request->session()->forget(WebsiteAccessService::SESSION_KEY);

        $this->activityLogger->log(
            action: 'master_admin.support_access_started',
            actor: $masterAdmin,
            subject: $company,
            metadata: [
                'company_id' => $company->id,
                'company_slug' => $company->slug,
                'reason' => $cleanReason,
            ],
            ipAddress: $request->ip(),
            companyId: $company->id,
            isPlatformEvent: true,
        );
    }

    public function exitSupportMode(User $masterAdmin, Request $request): ?int
    {
        abort_unless($masterAdmin->isMasterAdmin(), 403);

        $companyId = $request->session()->get(self::SUPPORT_COMPANY_SESSION_KEY);
        $request->session()->forget([
            self::SUPPORT_COMPANY_SESSION_KEY,
            self::SUPPORT_REASON_SESSION_KEY,
            WebsiteAccessService::SESSION_KEY,
        ]);

        if (is_numeric($companyId) && (int) $companyId > 0) {
            $this->activityLogger->log(
                action: 'master_admin.support_access_ended',
                actor: $masterAdmin,
                metadata: ['company_id' => (int) $companyId],
                ipAddress: $request->ip(),
                companyId: (int) $companyId,
                isPlatformEvent: true,
            );

            return (int) $companyId;
        }

        return null;
    }

    /**
     * Resolve the active company strictly from the user's verified active memberships
     * (or explicit Master Admin Controlled Support Mode session).
     * Frontend-supplied company IDs are NEVER trusted without membership validation.
     */
    public function resolveActiveCompany(?User $user, ?Request $request = null): ?Company
    {
        if ($user === null) {
            return null;
        }

        $support = $this->supportContext($user, $request);
        if ($support !== null) {
            return $support['company'];
        }

        $candidateIds = array_filter([
            $request?->hasSession() ? $request->session()->get(self::SESSION_KEY) : null,
            $user->active_company_id,
        ], static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0);

        foreach ($candidateIds as $candidateId) {
            $membership = CompanyMembership::query()
                ->with('company')
                ->where('user_id', $user->id)
                ->where('company_id', (int) $candidateId)
                ->where('is_active', true)
                ->first();

            if ($membership?->company !== null && ! $membership->company->trashed()) {
                return $membership->company;
            }
        }

        $fallback = CompanyMembership::query()
            ->with('company')
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($fallback?->company !== null && ! $fallback->company->trashed()) {
            if ($user->active_company_id !== $fallback->company->id) {
                $user->forceFill(['active_company_id' => $fallback->company->id])->save();
            }

            if ($request?->hasSession()) {
                $request->session()->put(self::SESSION_KEY, $fallback->company->id);
            }

            return $fallback->company;
        }

        return null;
    }

    /**
     * @return Collection<int, Company>
     */
    public function accessibleCompanies(User $user): Collection
    {
        return Company::query()
            ->whereHas('memberships', static function ($query) use ($user): void {
                $query->where('user_id', $user->id)->where('is_active', true);
            })
            ->orderBy('name')
            ->get();
    }

    public function switchCompany(User $user, Company $company, ?Request $request = null): void
    {
        $hasMembership = CompanyMembership::query()
            ->where('user_id', $user->id)
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->exists();

        abort_unless($hasMembership, 403, 'Anda tidak terdaftar sebagai anggota aktif perusahaan ini.');

        $user->forceFill(['active_company_id' => $company->id])->save();

        if ($request?->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $company->id);
            $request->session()->forget(WebsiteAccessService::SESSION_KEY);
        }
    }

    /**
     * Enforce strict tenant isolation for any company-owned resource.
     */
    public function assertBelongsToActiveCompany(User $user, ?int $resourceCompanyId, ?Request $request = null): void
    {
        if ($user->isMasterAdmin()) {
            return;
        }

        $activeCompany = $this->resolveActiveCompany($user, $request);

        // Legacy single-tenant users with no company memberships retain backward compatibility
        if ($activeCompany === null) {
            if ($resourceCompanyId !== null && ! $user->isAdmin()) {
                abort(403, 'Akses lintas perusahaan ditolak.');
            }

            return;
        }

        if ($resourceCompanyId === null || (int) $resourceCompanyId !== (int) $activeCompany->id) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses data milik perusahaan lain.');
        }
    }

    /**
     * Create a new company workspace and bind creator as Initial Workspace Owner (NOT automatically a verified legal rep).
     * Non-monopolizing: duplicate company names are allowed and generate concurrency-safe unique slugs.
     */
    public function createCompanyForUser(
        User $creator,
        string $name,
        ?string $billingEmail = null,
        ?string $timezone = null,
        bool $isInternal = false,
        ?string $ipAddress = null,
    ): Company {
        $normalizedName = CompanyIdentityProtectionService::normalizeCompanyName($name);
        $baseSlug = Str::slug($name) ?: 'workspace';

        // Concurrency-safe retry loop on slug unique constraint collision
        for ($attempt = 0; $attempt < 6; $attempt++) {
            try {
                return DB::transaction(function () use ($creator, $name, $normalizedName, $baseSlug, $attempt, $billingEmail, $timezone, $isInternal, $ipAddress): Company {
                    $slug = $attempt === 0 ? $baseSlug : $baseSlug.'-'.strtolower(Str::random(5));
                    $suffix = 1;
                    while (Company::withTrashed()->where('slug', $slug)->exists()) {
                        $suffix++;
                        $slug = $baseSlug.'-'.$suffix.($attempt > 0 ? '-'.strtolower(Str::random(3)) : '');
                    }

                    $initialVerification = $isInternal
                        ? CompanyVerificationStatus::CompanyVerified
                        : CompanyVerificationStatus::Unverified;

                    $company = Company::query()->create([
                        'name' => trim($name),
                        'normalized_name' => $normalizedName,
                        'slug' => $slug,
                        'status' => 'active',
                        'verification_status' => $initialVerification,
                        'is_initial_owner_verified_rep' => $isInternal,
                        'is_internal' => $isInternal,
                        'billing_email' => $billingEmail ?: $creator->email,
                        'timezone' => $timezone ?: (string) config('app.timezone', 'Asia/Jakarta'),
                        'created_by' => $creator->id,
                    ]);

                    CompanyMembership::query()->create([
                        'company_id' => $company->id,
                        'user_id' => $creator->id,
                        'role' => CompanyRole::CompanyAdmin,
                        'is_active' => true,
                        'is_initial_workspace_owner' => true,
                        'is_verified_representative' => $isInternal,
                        'invited_by' => $creator->id,
                        'joined_at' => now(),
                    ]);

                    $creator->forceFill(['active_company_id' => $company->id])->save();

                    $this->activityLogger->log(
                        action: 'company.created',
                        actor: $creator,
                        subject: $company,
                        metadata: [
                            'company_id' => $company->id,
                            'company_slug' => $company->slug,
                            'verification_status' => $initialVerification->value,
                            'is_internal' => $isInternal,
                        ],
                        ipAddress: $ipAddress,
                        companyId: $company->id,
                        isPlatformEvent: true,
                    );

                    return $company;
                });
            } catch (QueryException $e) {
                if ($attempt === 5) {
                    throw $e;
                }
            }
        }

        throw new \RuntimeException('Gagal membuat workspace unik. Silakan coba kembali.');
    }

    public function canManageCompany(User $user, ?Company $company): bool
    {
        if ($company === null) {
            return false;
        }

        if ($user->isMasterAdmin()) {
            return true;
        }

        return $user->isCompanyAdmin($company);
    }

    public function cacheKey(string $key, ?Company $company = null, ?int $websiteId = null): string
    {
        $companyPart = $company !== null ? 'c'.$company->id : 'c0';
        $websitePart = $websiteId !== null ? 'w'.$websiteId : 'w0';

        return "tenant:{$companyPart}:{$websitePart}:{$key}";
    }
}
