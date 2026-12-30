<?php

namespace Modules\RoleProfile\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;

class DestroyRoleProfileCompetencyAction
{
    use AsAction;

    public function handle(RoleProfileCompetency $competency): void
    {
        RoleProfile::whileDraft($competency->role_profile_id, function (RoleProfile $profile) use ($competency) {
            $competency->delete();
            ActivityLogger::record('role_profile', 'competency.deleted', $profile, ['actor_id' => auth()->id()] + $competency->only(['competency_id', 'competency_label', 'min_level', 'target_level', 'is_mandatory']));
        });
    }
}
