<?php

namespace Modules\Twin\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\Twin\Models\TwinStateNode;

class TwinStateNodePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::TWIN_MANAGE->value)
            || $user->can(P::TWIN_MANAGE_OWN->value);
    }

    public function viewSelf(User $user): bool
    {
        return $user->can(P::TWIN_VIEW->value)
            || $user->can(P::TWIN_MANAGE->value)
            || $user->can(P::TWIN_MANAGE_OWN->value);
    }

    public function view(User $user, TwinStateNode $node): bool
    {
        if ($user->can(P::TWIN_MANAGE->value)) {
            return true;
        }

        if ($user->can(P::TWIN_MANAGE_OWN->value)) {
            $organizationId = $node->person->canonical()->activeMembership()?->organization_id;

            return $organizationId !== null && $organizationId === $user->current_organization_id;
        }

        return $user->can(P::TWIN_VIEW->value)
            && $user->person !== null
            && $user->person->owns($node->person_id);
    }
}
