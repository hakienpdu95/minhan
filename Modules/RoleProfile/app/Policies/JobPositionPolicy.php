<?php

namespace Modules\RoleProfile\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\RoleProfile\Models\JobPosition;

class JobPositionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::CFM_FULL->value) || $user->can(P::ROLE_PROFILE_MANAGE_OWN->value);
    }

    public function view(User $user, JobPosition $jobPosition): bool
    {
        if ($user->can(P::CFM_FULL->value)) {
            return true;
        }

        return $user->can(P::ROLE_PROFILE_MANAGE_OWN->value)
            && $jobPosition->organization_id === $user->current_organization_id;
    }

    public function create(User $user): bool
    {
        return $user->can(P::CFM_FULL->value) || $user->can(P::ROLE_PROFILE_MANAGE_OWN->value);
    }

    public function update(User $user, JobPosition $jobPosition): bool
    {
        return $this->view($user, $jobPosition);
    }

    public function delete(User $user, JobPosition $jobPosition): bool
    {
        return $this->view($user, $jobPosition);
    }
}
