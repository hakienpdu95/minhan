<?php

namespace Modules\Person\Policies;

use App\Models\User;
use Modules\Person\Models\Invitation;

class InvitationPolicy
{
    private const MANAGE_ROLES = ['super-admin', 'system_admin', 'hr', 'ceo'];

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function view(User $user, Invitation $invitation): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function update(User $user, Invitation $invitation): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }
}
