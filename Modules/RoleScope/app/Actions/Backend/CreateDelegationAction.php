<?php

namespace Modules\RoleScope\Actions\Backend;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleScope\Data\Requests\CreateDelegationData;
use Modules\RoleScope\Enums\DelegationStatus;
use Modules\RoleScope\Models\Delegation;

/**
 * SRS01-FR-RBAC-007 (GAP_ANALYSIS_v1.0.md §3.3 RBAC-03): Delegation time-boxed,
 * chỉ với quyền delegator ĐANG CÓ (SRS01-BR-013: không mở rộng quyền gốc) —
 * validate permission_names ⊆ delegator->getAllPermissions(). Không cho delegate
 * quyền quản trị hệ thống/secret (SRS01-FR-RBAC-007 "Không được delegate quyền
 * admin hệ thống/secret management").
 */
class CreateDelegationAction
{
    /** Permission KHÔNG được delegate dù delegator có — quyền hệ thống/bí mật. */
    private const NON_DELEGABLE = [
        'system.config',
        'users.manage',
        'roles.manage',
        'integration.manage',
        'audit.view',
    ];

    use AsAction;

    public function handle(User $delegator, CreateDelegationData $data): Delegation
    {
        $delegatorPermissions = $delegator->getAllPermissions()->pluck('name')->all();

        $notOwned = array_diff($data->permission_names, $delegatorPermissions);
        if (!empty($notOwned)) {
            throw ValidationException::withMessages([
                'permission_names' => 'Không thể ủy quyền permission mà bạn không có: ' . implode(', ', $notOwned) . ' (SRS01-BR-013).',
            ]);
        }

        $nonDelegable = array_intersect($data->permission_names, self::NON_DELEGABLE);
        if (!empty($nonDelegable)) {
            throw ValidationException::withMessages([
                'permission_names' => 'Không được ủy quyền các permission quản trị hệ thống/bí mật: ' . implode(', ', $nonDelegable) . '.',
            ]);
        }

        if ((int) $data->delegatee_id === $delegator->id) {
            throw ValidationException::withMessages(['delegatee_id' => 'Không thể tự ủy quyền cho chính mình.']);
        }

        $delegation = Delegation::create([
            'delegator_id'      => $delegator->id,
            'delegatee_id'      => $data->delegatee_id,
            'permission_names'  => $data->permission_names,
            'reason'            => $data->reason,
            'start_at'          => $data->start_at,
            'end_at'            => $data->end_at,
            'status'            => now()->lt($data->start_at) ? DelegationStatus::Scheduled->value : DelegationStatus::Active->value,
            'created_by'        => auth()->id(),
        ]);

        activity()
            ->performedOn($delegation)
            ->withProperties(['delegatee_id' => $data->delegatee_id, 'permission_names' => $data->permission_names, 'reason' => $data->reason])
            ->log('delegation_created');

        return $delegation;
    }
}
