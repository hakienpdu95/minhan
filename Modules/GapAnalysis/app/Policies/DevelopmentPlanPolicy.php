<?php

namespace Modules\GapAnalysis\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\GapAnalysis\Models\DevelopmentPlan;

/** Ai xem được báo cáo khoảng cách thì xem được kế hoạch lập từ nó. Người học chỉ xem, không sửa. */
class DevelopmentPlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::GAP_DEV_MANAGE->value) || $user->can(P::GAP_DEV_VIEW_OWN->value);
    }

    public function view(User $user, DevelopmentPlan $plan): bool
    {
        return $user->can('view', $plan->gapAnalysis);
    }

    public function update(User $user, DevelopmentPlan $plan): bool
    {
        return $user->can(P::GAP_DEV_MANAGE->value) && $this->view($user, $plan);
    }

    public function approve(User $user, DevelopmentPlan $plan): bool
    {
        return $this->update($user, $plan) && ! in_array($user->id, [$plan->created_by, $plan->edited_by], true) && $plan->person->user_id !== $user->id;
    }
}
