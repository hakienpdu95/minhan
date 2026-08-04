<?php

namespace Modules\RoleScope\Actions\Backend;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleScope\Data\Requests\GrantRoleScopeData;
use Modules\RoleScope\Events\RoleScopeGranted;
use Modules\RoleScope\Models\UserRoleScope;
use Spatie\Permission\Models\Role;

class GrantRoleScopeAction
{
    use AsAction;

    /**
     * SRS01-FR-RBAC-005 (GAP_ANALYSIS_v1.0.md §3.3 RBAC-04): role nhạy cảm cần
     * two-person approval — không active ngay, chờ 1 người KHÁC approve
     * (ApproveRoleScopeGrantAction). OPEN-IAM-07 chưa chốt danh sách đầy đủ,
     * mặc định áp dụng cho super-admin/system_admin.
     */
    private const SENSITIVE_ROLE_NAMES = ['super-admin', 'system_admin'];

    public function handle(GrantRoleScopeData $data): UserRoleScope
    {
        $roleName    = Role::find($data->role_id)?->name;
        $isSensitive = in_array($roleName, self::SENSITIVE_ROLE_NAMES, true);

        $scope = UserRoleScope::create([
            'organization_id' => $data->organization_id,
            'user_id'         => $data->user_id,
            'role_id'         => $data->role_id,
            'approval_status' => $isSensitive ? 'pending_approval' : 'approved',
            'approved_by'     => $isSensitive ? null : auth()->id(),
            'approved_at'     => $isSensitive ? null : now(),
            'scope_branch_id' => $data->scope_branch_id,
            'scope_dept_id'   => $data->scope_dept_id,
            'granted_by'      => auth()->id(),
            'granted_at'      => now(),
            'expires_at'      => $data->expires_at ? \Carbon\Carbon::parse($data->expires_at) : null,
            'note'            => $data->note,
        ]);

        // KHÔNG assignRole() ở đây — RoleScope là lớp metadata/scope-tracking, việc
        // gán role Spatie thật nằm ở luồng khác (VD Modules/User/StoreUserAction).
        // approval_status='pending_approval' chỉ đánh dấu record này CHƯA hiệu lực —
        // nơi đọc UserRoleScope (Policy/scope check) phải tự lọc theo approval_status.

        event(new RoleScopeGranted($scope));

        return $scope;
    }
}
