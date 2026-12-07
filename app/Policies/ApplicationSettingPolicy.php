<?php

namespace App\Policies;

use App\Models\ApplicationSetting;
use App\Models\User;

class ApplicationSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive() && $user->isAdmin();
    }

    public function update(User $user, ?ApplicationSetting $setting = null): bool
    {
        return $user->isActive() && $user->isAdmin();
    }
}
