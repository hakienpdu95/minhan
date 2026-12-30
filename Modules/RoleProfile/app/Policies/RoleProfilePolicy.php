<?php

namespace Modules\RoleProfile\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Modules\RoleProfile\Models\RoleProfile;

class RoleProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::CFM_FULL->value) || $user->can(P::ROLE_PROFILE_MANAGE_OWN->value);
    }

    public function view(User $user, RoleProfile $roleProfile): bool
    {
        if ($user->can(P::CFM_FULL->value)) {
            return true;
        }

        return $user->can(P::ROLE_PROFILE_MANAGE_OWN->value)
            && $roleProfile->organization_id === $user->current_organization_id;
    }

    public function create(User $user): bool
    {
        return $user->can(P::CFM_FULL->value) || $user->can(P::ROLE_PROFILE_MANAGE_OWN->value);
    }

    public function update(User $user, RoleProfile $roleProfile): bool
    {
        return $this->view($user, $roleProfile);
    }

    /** Quản trị cao nhất đi qua mọi policy, nên DestroyRoleProfileAction vẫn phải tự kiểm. */
    public function delete(User $user, RoleProfile $roleProfile): Response
    {
        return match (true) {
            ! $this->view($user, $roleProfile) => Response::deny(),
            ! $roleProfile->isDraft()          => Response::deny(RoleProfile::UNDELETABLE),
            default                            => Response::allow(),
        };
    }
}
