<?php

namespace Modules\User\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(P::IAM_FULL->value)
            || $actor->can(P::USERS_VIEW->value)
            || $actor->can(P::USERS_MANAGE->value)
            || $actor->can(P::USERS_HR->value);
    }

    public function view(User $actor, User $target): bool
    {
        if ($actor->can(P::IAM_FULL->value)) {
            return true;
        }

        if ($actor->can(P::USERS_VIEW->value) || $actor->can(P::USERS_MANAGE->value) || $actor->can(P::USERS_HR->value)) {
            return $actor->current_organization_id === $target->organization_id;
        }

        return false;
    }

    public function create(User $actor): bool
    {
        return $actor->can(P::IAM_FULL->value) || $actor->can(P::USERS_MANAGE->value);
    }

    public function update(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return false;
        }

        if ($actor->can(P::IAM_FULL->value)) {
            return true;
        }

        if ($actor->can(P::USERS_MANAGE->value)) {
            return $actor->current_organization_id === $target->organization_id;
        }

        return false;
    }

    public function delete(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return false;
        }

        return $actor->can(P::IAM_FULL->value);
    }
}
