<?php

namespace Modules\CompetencyFramework\Policies;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Modules\CompetencyFramework\Models\CompetencyFramework;

/**
 * Khung có thể thuộc một tổ chức (organization_id) nhưng ai được sửa không phụ thuộc điều đó: không có "manage_own" như RoleProfilePolicy.
 * Tổ chức nào được chọn khung nào: CompetencyFramework::scopeUsableBy().
 * cfm.full là quyền duy nhất được tạo/sửa/xóa; cfm.approve được duyệt, chưa gắn với một Sở cụ thể;
 * role_profile.manage_own chỉ được xem (để chọn competency_id khi gán vào role_profile_competencies).
 */
class CompetencyFrameworkPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(P::CFM_FULL->value) || $user->can(P::CFM_APPROVE->value) || $user->can(P::ROLE_PROFILE_MANAGE_OWN->value);
    }

    public function view(User $user, CompetencyFramework $framework): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(P::CFM_FULL->value);
    }

    public function update(User $user, CompetencyFramework $framework): bool
    {
        return $user->can(P::CFM_FULL->value);
    }

    /** Người duyệt còn phải khác người gửi, kiểm tra ở CompetencyFramework::approve(). */
    public function approve(User $user, CompetencyFramework $framework): bool
    {
        return $user->can(P::CFM_APPROVE->value);
    }

    public function delete(User $user, CompetencyFramework $framework): bool
    {
        return $user->can(P::CFM_FULL->value);
    }
}
