<?php

namespace Modules\GapAnalysis\Policies;

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum;
use App\Models\Person;
use App\Models\User;
use Modules\GapAnalysis\Models\GapAnalysis;

class GapAnalysisPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::GAP_DEV_MANAGE->value) || $user->can(P::GAP_DEV_VIEW_OWN->value);
    }

    /** Chỉ xét phạm vi. Đồng ý của người đó kiểm tra ở controller, vì phải áp dụng cho cả quản trị cao nhất. */
    public function view(User $user, GapAnalysis $analysis): bool
    {
        if ($this->viewAny($user) && $user->person?->owns($analysis->person_id)) {
            return true;
        }

        if ($user->can(P::GAP_DEV_MANAGE->value)) {
            if ($user->hasRole(RoleEnum::BusinessAdmin->value)) {
                return true;
            }

            $organizationId = $analysis->roleProfile->organization_id;

            return $organizationId === $user->current_organization_id && Person::activeIn($organizationId)->whereKey($analysis->person_id)->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }
}
