<?php

namespace Modules\CompetencyFramework\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/**
 * Từ điển năng lực là dữ liệu toàn cục (không organization_id) — không có khái niệm
 * "manage_own" như RoleProfilePolicy. cfm.full là quyền duy nhất được tạo/sửa/xóa;
 * role_profile.manage_own chỉ được xem (để chọn competency_id khi gán vào role_profile_competencies).
 */
class CompetencyFrameworkPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::CFM_FULL->value) || $user->can(P::ROLE_PROFILE_MANAGE_OWN->value);
    }

    public function view(User $user, CompetencyFramework $framework): bool
    {
        return $user->can(P::CFM_FULL->value) || $user->can(P::ROLE_PROFILE_MANAGE_OWN->value);
    }

    public function create(User $user): bool
    {
        return $user->can(P::CFM_FULL->value);
    }

    public function update(User $user, CompetencyFramework $framework): bool
    {
        return $user->can(P::CFM_FULL->value);
    }

    public function delete(User $user, CompetencyFramework $framework): bool
    {
        return $user->can(P::CFM_FULL->value);
    }
}
