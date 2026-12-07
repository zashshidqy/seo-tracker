<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isActive() && $actor->isAdmin();
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->isActive() && ($actor->isAdmin() || $actor->getKey() === $target->getKey());
    }

    public function create(User $actor): bool
    {
        return $actor->isActive() && $actor->isAdmin();
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->isActive() && $actor->isAdmin();
    }

    public function deactivate(User $actor, User $target): bool
    {
        return $actor->isActive()
            && $actor->isAdmin()
            && $actor->getKey() !== $target->getKey();
    }
}
