<?php

namespace App\Policies;

use App\Models\AiSeoAnalysis;
use App\Models\User;

class AiSeoAnalysisPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive();
    }

    public function view(User $user, AiSeoAnalysis $analysis): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        return $user->isAdmin() || (int) $analysis->user_id === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isActive() && ($user->isAdmin() || $user->isSeoStaff());
    }
}
