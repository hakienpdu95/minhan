<?php

namespace Modules\RoleScope\Policies;

use App\Models\User;
use Modules\RoleScope\Models\UserRoleScope;

class UserRoleScopePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'system_admin', 'hr', 'ceo']);
    }

    public function view(User $user, UserRoleScope $scope): bool
    {
        return $user->hasAnyRole(['super-admin', 'system_admin', 'hr', 'ceo']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'system_admin', 'hr']);
    }

    public function update(User $user, UserRoleScope $scope): bool
    {
        return $user->hasAnyRole(['super-admin', 'system_admin', 'hr']);
    }

    public function delete(User $user, UserRoleScope $scope): bool
    {
        return $user->hasAnyRole(['super-admin', 'system_admin']);
    }

    /** SRS01-BR-012 (RBAC-04): admin role, nhưng KHÔNG phải người tạo yêu cầu (SoD). */
    public function approve(User $user, UserRoleScope $scope): bool
    {
        return $user->hasAnyRole(['super-admin', 'system_admin']) && $user->id !== $scope->granted_by;
    }
}
