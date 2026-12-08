<?php

namespace App\Services;

use App\Models\MarketingSetting;
use App\Models\User;

class MarketingAccess
{
    public static function allowedRoles(): array
    {
        $roles = MarketingSetting::query()->where('key', 'allowed_roles')->first()?->value;

        return array_values(array_filter(is_array($roles) ? $roles : [], fn ($role) => is_string($role) && $role !== 'admin'));
    }

    public static function allows(?User $user): bool
    {
        return $user !== null
            && ($user->user_role === 'admin' || in_array($user->user_role, self::allowedRoles(), true));
    }
}
