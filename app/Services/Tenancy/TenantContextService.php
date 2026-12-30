<?php

namespace App\Services\Tenancy;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TenantContextService
{
    public const SESSION_KEY = 'active_company_id';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Resolve the active company strictly from the user's verified active memberships.
     * Frontend-supplied company IDs are NEVER trusted without membership validation.
     */
    public function resolveActiveCompany(?User $user, ?Request $request = null): ?Company
    {
        if ($user === null) {
            return null;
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
     * Create a new company workspace and bind creator as Company Admin.
     */
    public function createCompanyForUser(
        User $creator,
        string $name,
        ?string $billingEmail = null,
        ?string $timezone = null,
        bool $isInternal = false,
        ?string $ipAddress = null,
    ): Company {
        return DB::transaction(function () use ($creator, $name, $billingEmail, $timezone, $isInternal, $ipAddress): Company {
            $baseSlug = Str::slug($name);
            if ($baseSlug === '') {
                $baseSlug = 'company';
            }
            $slug = $baseSlug;
            $suffix = 1;
            while (Company::withTrashed()->where('slug', $slug)->exists()) {
                $suffix++;
                $slug = $baseSlug.'-'.$suffix;
            }

            $company = Company::query()->create([
                'name' => trim($name),
                'slug' => $slug,
                'status' => 'active',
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
                    'is_internal' => $isInternal,
                ],
                ipAddress: $ipAddress,
                companyId: $company->id,
                isPlatformEvent: true,
            );

            return $company;
        });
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
