<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Audit;
use App\Models\User;

class AuditPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive();
    }

    public function view(User $user, Audit $audit): bool
    {
        return $user->isActive();
    }

    public function compare(User $user): bool
    {
        return $user->isActive();
    }

    public function create(User $user): bool
    {
        return $user->isActive() && ($user->hasRole(UserRole::Admin, UserRole::SeoStaff) || $user->isCompanyAdmin());
    }
}
