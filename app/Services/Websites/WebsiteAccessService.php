<?php

namespace App\Services\Websites;

use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

class WebsiteAccessService
{
    public const SESSION_KEY = 'active_website_id';

    /**
     * @return Collection<int, Website>
     */
    public function accessibleWebsites(User $user): Collection
    {
        return Website::query()
            ->accessibleBy($user)
            ->orderBy('name')
            ->get();
    }

    public function canAccess(User $user, Website $website): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ((int) $website->created_by === (int) $user->id) {
            return true;
        }

        return $website->users()->where('users.id', $user->id)->exists();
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

        return Website::query()->accessibleBy($user)->orderBy('id')->first();
    }

    public function switchWebsite(Request $request, Website $website): void
    {
        abort_unless($this->canAccess($request->user(), $website), 403);

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $website->id);
        }
    }
}
