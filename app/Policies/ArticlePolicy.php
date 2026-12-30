<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Article;
use App\Models\User;

class ArticlePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive();
    }

    public function view(User $user, Article $article): bool
    {
        return $user->isActive();
    }

    public function create(User $user): bool
    {
        return $user->isActive() && ($user->hasRole(UserRole::Admin, UserRole::SeoStaff) || $user->isCompanyAdmin());
    }

    public function update(User $user, Article $article): bool
    {
        return $user->isActive() && ($user->hasRole(UserRole::Admin, UserRole::SeoStaff) || $user->isCompanyAdmin());
    }

    public function import(User $user): bool
    {
        return $user->isActive() && ($user->hasRole(UserRole::Admin, UserRole::SeoStaff) || $user->isCompanyAdmin());
    }

    public function audit(User $user, Article $article): bool
    {
        return $user->isActive()
            && $article->is_active
            && ($user->hasRole(UserRole::Admin, UserRole::SeoStaff) || $user->isCompanyAdmin());
    }

    /**
     * Least-privilege archive policy per 13_API_ROUTE_SPEC.md & DEC-005.
     */
    public function delete(User $user, Article $article): bool
    {
        return $user->isActive() && ($user->isAdmin() || $user->isCompanyAdmin());
    }
}
