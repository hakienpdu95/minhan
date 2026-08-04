<?php

namespace Modules\DecisionLog\Policies;

use App\Enums\PermissionEnum;
use App\Models\User;
use Modules\DecisionLog\Models\OpenDecision;

/**
 * viewAny/view theo permission open_decision.view — cấp rộng cho các role nội bộ
 * THUCHOCVN (không cấp cho role BCOS project-facing như consultant/customer_success,
 * xem config/permissions.php). "Chốt" quyết định (decide) và tạo/sửa mục Register
 * (create/update) giới hạn ở vai trò gần nhất với PO/Tech Lead trong RoleEnum hiện có
 * (ceo ~ PO, system_admin ~ Tech Lead) — xem GAP_ANALYSIS_v1.0.md §3.2(D) RBAC-01:
 * permission catalog theo persona thật (PO/Method/Security/...) chưa tồn tại, đây
 * là proxy tạm bằng role/permission sẵn có.
 */
class OpenDecisionPolicy
{
    private const MANAGE_ROLES = ['super-admin', 'system_admin', 'ceo'];

    public function viewAny(User $user): bool
    {
        return $user->hasRole('super-admin') || $user->can(PermissionEnum::OPEN_DECISION_VIEW->value);
    }

    public function view(User $user, OpenDecision $decision): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function update(User $user, OpenDecision $decision): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }

    public function decide(User $user, OpenDecision $decision): bool
    {
        return $user->hasAnyRole(self::MANAGE_ROLES);
    }
}
