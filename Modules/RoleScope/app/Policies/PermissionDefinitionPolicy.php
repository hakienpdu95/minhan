<?php

namespace Modules\RoleScope\Policies;

use App\Models\User;

class PermissionDefinitionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'system_admin', 'ceo']);
    }
}
