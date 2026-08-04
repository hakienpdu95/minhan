<?php

namespace Modules\Person\Policies;

use App\Models\User;
use Modules\Person\Models\Person;

class PersonPolicy
{
    private const MANAGE_ROLES = ['super-admin', 'system_admin', 'hr', 'ceo'];

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function view(User $user, Person $person): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES) || $user->id === $person->user_id;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function update(User $user, Person $person): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }
}
