<?php

namespace Modules\RoleProfile\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Data\StoreRoleProfileTaskData;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileTask;

class StoreRoleProfileTaskAction
{
    use AsAction;

    public function handle(RoleProfile $roleProfile, StoreRoleProfileTaskData $data): RoleProfileTask
    {
        return $roleProfile->tasks()->create([
            'name'             => $data->name,
            'frequency'        => $data->frequency,
            'description'      => $data->description,
            'complexity_level' => $data->complexity_level?->value,
            'risk_level'       => $data->risk_level?->value,
            'expected_output'     => $data->expected_output,
            'evaluation_criteria' => $data->evaluation_criteria,
        ]);
    }
}
