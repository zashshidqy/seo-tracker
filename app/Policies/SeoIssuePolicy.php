<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\SeoIssue;
use App\Models\User;

class SeoIssuePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive();
    }

    public function view(User $user, SeoIssue $issue): bool
    {
        return $user->isActive();
    }

    public function update(User $user, SeoIssue $issue): bool
    {
        return $user->isActive() && ($user->hasRole(UserRole::Admin, UserRole::SeoStaff) || $user->isCompanyAdmin());
    }
}
