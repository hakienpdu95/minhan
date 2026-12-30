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
        return RoleProfile::whileDraft($roleProfile->id, fn () => $roleProfile->tasks()->create([
            'name'             => $data->name,
            'description'      => $data->description,
            'expected_output'     => $data->expected_output,
            'evaluation_criteria' => $data->evaluation_criteria,
        ]));
    }
}
