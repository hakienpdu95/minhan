<?php

namespace Modules\GapAnalysis\Policies;

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum;
use App\Models\User;
use Modules\GapAnalysis\Models\GapAnalysis;

class GapAnalysisPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::GAP_DEV_MANAGE->value) || $user->can(P::GAP_DEV_VIEW_OWN->value);
    }

    public function view(User $user, GapAnalysis $analysis): bool
    {
        if ($user->can(P::GAP_DEV_MANAGE->value)) {
            if ($user->hasRole(RoleEnum::BusinessAdmin->value)) {
                return true;
            }

            $organizationId = $analysis->person->activeMembership()?->organization_id;

            return $organizationId !== null && $organizationId === $user->current_organization_id;
        }

        return $user->can(P::GAP_DEV_VIEW_OWN->value)
            && $user->person !== null
            && $user->person->id === $analysis->person_id;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }
}
