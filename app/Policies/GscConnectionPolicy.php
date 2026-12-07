<?php

namespace App\Policies;

use App\Enums\UserRole;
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
        return $user->isActive();
    }

    public function connect(User $user): bool
    {
        return $user->isActive() && $user->isAdmin();
    }

    public function selectProperty(User $user, GscConnection $connection): bool
    {
        return $user->isActive() && $user->isAdmin();
    }

    public function disconnect(User $user, GscConnection $connection): bool
    {
        return $user->isActive() && $user->isAdmin();
    }

    public function test(User $user, GscConnection $connection): bool
    {
        return $user->isActive() && $user->isAdmin();
    }

    public function sync(User $user, ?GscConnection $connection = null): bool
    {
        return $user->isActive() && $user->hasRole(UserRole::Admin, UserRole::SeoStaff);
    }
}
