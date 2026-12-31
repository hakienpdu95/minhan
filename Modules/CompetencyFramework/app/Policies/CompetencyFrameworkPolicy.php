<?php

namespace Modules\CompetencyFramework\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/**
 * Xem được khung dùng chung và khung của tổ chức mình (CompetencyFramework::scopeUsableBy()).
 * cfm.full tạo/sửa/xóa, cfm.approve duyệt, đều chỉ với khung riêng của tổ chức mình. Khung dùng chung ảnh hưởng mọi tổ chức
 * nên chỉ super-admin soạn và duyệt, đi qua Gate::before. role_profile.manage_own chỉ được xem (để chọn competency_id khi gán vào role_profile_competencies).
 */
class CompetencyFrameworkPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::CFM_FULL->value) || $user->can(P::CFM_APPROVE->value) || $user->can(P::ROLE_PROFILE_MANAGE_OWN->value);
    }

    public function view(User $user, CompetencyFramework $framework): bool
    {
        return $this->viewAny($user) && $framework->isUsableBy($user->organization_id);
    }

    public function create(User $user): bool
    {
        return $user->can(P::CFM_FULL->value);
    }

    public function update(User $user, CompetencyFramework $framework): bool
    {
        return $user->can(P::CFM_FULL->value) && $user->managesOrganization($framework->organization_id);
    }

    /** Người duyệt còn phải khác người gửi, kiểm tra ở CompetencyFramework::approve(). */
    public function approve(User $user, CompetencyFramework $framework): bool
    {
        return $user->can(P::CFM_APPROVE->value) && $user->managesOrganization($framework->organization_id);
    }

    public function delete(User $user, CompetencyFramework $framework): bool
    {
        return $user->can(P::CFM_FULL->value) && $user->managesOrganization($framework->organization_id);
    }
}
