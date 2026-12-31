<?php

namespace Modules\GapAnalysis\Policies;

use App\Enums\PermissionEnum as P;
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

        $organizationId = $analysis->roleProfile->organization_id;

        return $user->can(P::GAP_DEV_MANAGE->value) && $user->managesOrganization($organizationId)
            && Person::activeIn($organizationId)->whereKey($analysis->person_id)->exists();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }
}
