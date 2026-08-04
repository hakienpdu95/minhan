<?php

namespace Modules\Position\Policies;

use App\Models\User;
use Modules\Position\Models\Position;

class PositionPolicy
{
    private const MANAGE_ROLES = ['super-admin', 'system_admin', 'hr', 'ceo'];

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Position $position): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function update(User $user, Position $position): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function delete(User $user, Position $position): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }
}
