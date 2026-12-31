<?php

namespace Modules\Twin\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\Person;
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

    /** Chỉ xét phạm vi. Đồng ý của người đó kiểm tra ở controller, vì phải áp dụng cho cả quản trị cao nhất. */
    public function view(User $user, TwinStateNode $node): bool
    {
        if ($this->viewSelf($user) && $user->person?->owns($node->person_id)) {
            return true;
        }

        if ($user->can(P::TWIN_MANAGE->value)) {
            return true;
        }

        if ($user->can(P::TWIN_MANAGE_OWN->value)) {
            return $node->organization_id === $user->current_organization_id
                && Person::activeIn($node->organization_id)->whereKey($node->person_id)->exists();
        }

        return false;
    }
}
