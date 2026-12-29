<?php

namespace Modules\RoleProfile\Actions;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Data\UpdateRoleProfileData;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;

class UpdateRoleProfileAction
{
    use AsAction;

    public function handle(RoleProfile $roleProfile, UpdateRoleProfileData $data): RoleProfile
    {
        if ($data->status === RoleProfileStatus::Active && $roleProfile->status !== RoleProfileStatus::Active && ($open = $roleProfile->issues()->open()->count())) {
            throw ValidationException::withMessages(['status' => "Còn {$open} điểm cần rà soát, chưa cho hiệu lực được."]);
        }

        $roleProfile->update([
            'status'               => $data->status->value,
            'effective_from'       => $data->effective_from,
            'effective_to'         => $data->effective_to,
            'target_output'        => $data->target_output,
            'responsibility_scope' => $data->responsibility_scope,
            'review_cycle_months'  => $data->review_cycle_months,
            'approver_id'          => $data->approver_id,
        ] + ($data->job_description === null ? [] : [
            'job_description' => array_filter($data->job_description + ($roleProfile->job_description ?? []), fn ($text) => $text !== null && $text !== ''),
        ]));

        return $roleProfile;
    }
}
