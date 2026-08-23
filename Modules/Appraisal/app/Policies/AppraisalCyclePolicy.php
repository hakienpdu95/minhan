<?php

namespace Modules\Appraisal\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\Appraisal\Models\AppraisalCycle;

class AppraisalCyclePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::APPRAISAL_MANAGE->value) || $user->can(P::APPRAISAL_MANAGE_OWN->value);
    }

    public function view(User $user, AppraisalCycle $cycle): bool
    {
        if ($user->can(P::APPRAISAL_MANAGE->value)) {
            return true;
        }

        return $user->can(P::APPRAISAL_MANAGE_OWN->value)
            && $cycle->organization_id === $user->current_organization_id;
    }

    public function create(User $user): bool
    {
        return $user->can(P::APPRAISAL_MANAGE->value) || $user->can(P::APPRAISAL_MANAGE_OWN->value);
    }

    public function update(User $user, AppraisalCycle $cycle): bool
    {
        return $this->view($user, $cycle);
    }

    public function delete(User $user, AppraisalCycle $cycle): bool
    {
        return $this->view($user, $cycle);
    }
}
