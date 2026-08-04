<?php

namespace Modules\Person\Policies;

use App\Models\User;
use Modules\Person\Models\Assignment;

class AssignmentPolicy
{
    private const MANAGE_ROLES = ['super-admin', 'system_admin', 'hr', 'ceo'];

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function view(User $user, Assignment $assignment): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function update(User $user, Assignment $assignment): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }
}
