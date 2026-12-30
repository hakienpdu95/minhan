<?php

namespace Modules\RoleProfile\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;

/** Đổi mức cần đạt của một năng lực. Chỉ ở bản nháp. */
class UpdateRoleProfileCompetencyAction
{
    use AsAction;

    /** @param array{min_level: int, target_level: int, is_mandatory: bool} $values */
    public function handle(RoleProfileCompetency $competency, array $values): void
    {
        RoleProfile::whileDraft($competency->role_profile_id, function (RoleProfile $profile) use ($competency, $values) {
            $from = $competency->only(array_keys($values));
            $competency->update($values);
            if ($competency->wasChanged()) {
                ActivityLogger::record('role_profile', 'competency.updated', $profile, ['actor_id' => auth()->id(), 'competency' => $competency->competency_label, 'from' => $from, 'to' => $values]);
            }
        });
    }
}
