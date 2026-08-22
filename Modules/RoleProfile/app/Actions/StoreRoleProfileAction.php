<?php

namespace Modules\RoleProfile\Actions;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Data\StoreRoleProfileData;
use Modules\RoleProfile\Models\RoleProfile;

class StoreRoleProfileAction
{
    use AsAction;

    public function handle(User $actor, StoreRoleProfileData $data): RoleProfile
    {
        $organizationId = $actor->can(P::CFM_FULL->value)
            ? $data->organization_id
            : $actor->organization_id;

        return RoleProfile::create([
            'organization_id'      => $organizationId,
            'job_position_id'      => $data->job_position_id,
            'version'              => $data->version,
            'status'               => $data->status->value,
            'effective_from'       => $data->effective_from,
            'effective_to'         => $data->effective_to,
            'target_output'        => $data->target_output,
            'responsibility_scope' => $data->responsibility_scope,
            'review_cycle_months'  => $data->review_cycle_months,
            'approver_id'          => $data->approver_id,
        ]);
    }
}
