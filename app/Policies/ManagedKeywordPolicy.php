<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ManagedKeyword;
use App\Models\User;

class ManagedKeywordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive();
    }

    public function view(User $user, ManagedKeyword $managedKeyword): bool
    {
        return $user->isActive();
    }

    public function create(User $user): bool
    {
        return $user->isActive() && $user->hasRole(UserRole::Admin, UserRole::SeoStaff);
    }

    public function update(User $user, ManagedKeyword $managedKeyword): bool
    {
        return $user->isActive() && $user->hasRole(UserRole::Admin, UserRole::SeoStaff);
    }

    public function delete(User $user, ManagedKeyword $managedKeyword): bool
    {
        return $user->isActive() && $user->hasRole(UserRole::Admin, UserRole::SeoStaff);
    }

    public function sync(User $user): bool
    {
        return $user->isActive() && $user->hasRole(UserRole::Admin, UserRole::SeoStaff);
    }
}
