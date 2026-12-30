<?php

namespace App\Policies;

use App\Enums\CompanyRole;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\GscConnection;
use App\Models\User;

class GscConnectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive();
    }

    public function view(User $user, GscConnection $connection): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        if ($user->isMasterAdmin() || ($user->isAdmin() && $user->active_company_id === null)) {
            return true;
        }

        if ($connection->company_id !== null && $user->active_company_id !== null) {
            return (int) $connection->company_id === (int) $user->active_company_id;
        }

        return true;
    }

    public function connect(User $user): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        if ($user->isAdmin() || $user->isMasterAdmin()) {
            return true;
        }

        return $this->isActiveCompanyManager($user);
    }

    public function selectProperty(User $user, GscConnection $connection): bool
    {
        return $this->canManageConnection($user, $connection);
    }

    public function disconnect(User $user, GscConnection $connection): bool
    {
        return $this->canManageConnection($user, $connection);
    }

    public function test(User $user, GscConnection $connection): bool
    {
        return $this->canManageConnection($user, $connection);
    }

    public function sync(User $user, ?GscConnection $connection = null): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        if ($connection !== null && ! $this->view($user, $connection)) {
            return false;
        }

        if ($user->hasRole(UserRole::Admin, UserRole::SeoStaff) || $user->isMasterAdmin()) {
            return true;
        }

        return $this->isActiveCompanyManager($user);
    }

    private function canManageConnection(User $user, GscConnection $connection): bool
    {
        if (! $this->connect($user)) {
            return false;
        }

        if ($user->isMasterAdmin() || ($user->isAdmin() && $user->active_company_id === null)) {
            return true;
        }

        if ($connection->company_id !== null) {
            return $user->active_company_id !== null
                && (int) $connection->company_id === (int) $user->active_company_id;
        }

        return (int) $connection->user_id === (int) $user->id || $user->isAdmin();
    }

    private function isActiveCompanyManager(User $user): bool
    {
        if ($user->active_company_id === null) {
            return false;
        }

        if (Company::query()
            ->where('id', $user->active_company_id)
            ->where('owner_user_id', $user->id)
            ->exists()) {
            return true;
        }

        return CompanyMembership::query()
            ->where('company_id', $user->active_company_id)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->where('role', CompanyRole::CompanyAdmin->value)
            ->exists();
    }
}
