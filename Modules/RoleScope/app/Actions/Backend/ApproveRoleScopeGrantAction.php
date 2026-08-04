<?php

namespace Modules\RoleScope\Actions\Backend;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleScope\Models\UserRoleScope;

/**
 * SRS01-FR-RBAC-005 (GAP_ANALYSIS_v1.0.md §3.3 RBAC-04): người approve PHẢI
 * khác người granted_by (two-person / Separation of Duties) — SRS01-BR-012:
 * "Role nhạy cảm không được tự phê duyệt nếu SoD policy bật".
 */
class ApproveRoleScopeGrantAction
{
    use AsAction;

    public function handle(UserRoleScope $scope, int $approverId): UserRoleScope
    {
        if ($scope->approval_status !== 'pending_approval') {
            throw ValidationException::withMessages(['approval_status' => 'Scope này không ở trạng thái chờ duyệt.']);
        }

        if ($scope->granted_by === $approverId) {
            throw ValidationException::withMessages(['approver' => 'Người duyệt phải khác người tạo yêu cầu (SoD — SRS01-BR-012).']);
        }

        $scope->update([
            'approval_status' => 'approved',
            'approved_by'      => $approverId,
            'approved_at'      => now(),
        ]);

        activity()->performedOn($scope)->withProperties(['approver_id' => $approverId])->log('role_scope_approved');

        return $scope;
    }

    public function reject(UserRoleScope $scope, int $approverId, string $reason): UserRoleScope
    {
        if ($scope->granted_by === $approverId) {
            throw ValidationException::withMessages(['approver' => 'Người duyệt phải khác người tạo yêu cầu (SoD — SRS01-BR-012).']);
        }

        $scope->update([
            'approval_status' => 'rejected',
            'approved_by'      => $approverId,
            'approved_at'      => now(),
            'note'             => trim(($scope->note ? $scope->note . ' | ' : '') . 'Rejected: ' . $reason),
        ]);

        activity()->performedOn($scope)->withProperties(['approver_id' => $approverId, 'reason' => $reason])->log('role_scope_rejected');

        return $scope;
    }
}
