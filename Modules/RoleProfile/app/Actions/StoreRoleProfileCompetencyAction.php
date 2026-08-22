<?php

namespace Modules\RoleProfile\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Data\StoreRoleProfileCompetencyData;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;

class StoreRoleProfileCompetencyAction
{
    use AsAction;

    public function handle(RoleProfile $roleProfile, StoreRoleProfileCompetencyData $data): RoleProfileCompetency
    {
        return $roleProfile->competencies()->create([
            'competency_label' => $data->competency_label,
            'min_level'        => $data->min_level,
            'target_level'     => $data->target_level,
            'is_mandatory'     => $data->is_mandatory,
        ]);
    }
}
