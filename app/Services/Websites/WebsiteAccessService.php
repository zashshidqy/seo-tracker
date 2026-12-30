<?php

namespace App\Services\Websites;

use App\Models\User;
use App\Models\Website;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

class WebsiteAccessService
{
    public const SESSION_KEY = 'active_website_id';

    /**
     * @return Collection<int, Website>
     */
    public function accessibleWebsites(User $user, bool $includeCompetitors = false): Collection
    {
        return Website::query()
            ->accessibleBy($user)
            ->when(! $includeCompetitors, fn ($q) => $q->own())
            ->orderBy('name')
            ->get();
    }

    public function canAccess(User $user, Website $website): bool
    {
        if ($user->isMasterAdmin()) {
            return true;
        }

        $activeCompany = app(TenantContextService::class)->resolveActiveCompany($user);
        if ($activeCompany !== null) {
            return (int) $website->company_id === (int) $activeCompany->id;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ((int) $website->created_by === (int) $user->id) {
            return true;
        }

        return $website->users()->where('users.id', $user->id)->exists();
    }

    public function canManage(User $user, ?Website $website = null): bool
    {
        if ($user->isMasterAdmin()) {
            return true;
        }

        $activeCompany = app(TenantContextService::class)->resolveActiveCompany($user);
        if ($activeCompany !== null) {
            if (! $user->isCompanyAdmin($activeCompany)) {
                return false;
            }

            if ($website !== null && (int) $website->company_id !== (int) $activeCompany->id) {
                return false;
            }

            return true;
        }

        return $user->isAdmin();
    }

    public function resolveSelectedWebsite(Request $request, ?int $explicitWebsiteId = null): ?Website
    {
        $user = $request->user();
        if ($user === null) {
            return null;
        }

        $candidateId = $explicitWebsiteId;
        if ($candidateId === null && $request->filled('website_id')) {
            $candidateId = (int) $request->query('website_id');
        }
        if ($candidateId === null && $request->hasSession()) {
            $sessionId = $request->session()->get(self::SESSION_KEY);
            $candidateId = is_numeric($sessionId) ? (int) $sessionId : null;
        }

        if ($candidateId !== null && $candidateId > 0) {
            $found = Website::query()->accessibleBy($user)->find($candidateId);
            if ($found !== null) {
                return $found;
            }
        }

        return Website::query()->accessibleBy($user)->own()->orderBy('id')->first();
    }

    public function switchWebsite(Request $request, Website $website): void
    {
        abort_unless($this->canAccess($request->user(), $website), 403);

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $website->id);
        }
    }
}
