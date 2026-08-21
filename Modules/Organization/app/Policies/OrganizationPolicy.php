<?php

namespace Modules\Organization\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\Organization\Models\Organization;

class OrganizationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::SYS_CONFIG_MANAGE->value);
    }

    public function view(User $user, Organization $organization): bool
    {
        if ($user->can(P::SYS_CONFIG_MANAGE->value)) {
            return true;
        }

        return $organization->owner_id === $user->id
            || $organization->members()->where('user_id', $user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can(P::SYS_CONFIG_MANAGE->value);
    }

    public function update(User $user, Organization $organization): bool
    {
        if ($user->can(P::SYS_CONFIG_MANAGE->value)) {
            return true;
        }

        return $organization->owner_id === $user->id;
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $user->can(P::SYS_CONFIG_MANAGE->value);
    }
}
