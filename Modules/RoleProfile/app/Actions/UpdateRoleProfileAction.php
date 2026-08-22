<?php

namespace Modules\RoleProfile\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Data\UpdateRoleProfileData;
use Modules\RoleProfile\Models\RoleProfile;

class UpdateRoleProfileAction
{
    use AsAction;

    public function handle(RoleProfile $roleProfile, UpdateRoleProfileData $data): RoleProfile
    {
        $roleProfile->update([
            'status'               => $data->status->value,
            'effective_from'       => $data->effective_from,
            'effective_to'         => $data->effective_to,
            'target_output'        => $data->target_output,
            'responsibility_scope' => $data->responsibility_scope,
            'review_cycle_months'  => $data->review_cycle_months,
            'approver_id'          => $data->approver_id,
        ]);

        return $roleProfile;
    }
}
