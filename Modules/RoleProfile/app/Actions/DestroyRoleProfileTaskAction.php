<?php

namespace Modules\RoleProfile\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileTask;

class DestroyRoleProfileTaskAction
{
    use AsAction;

    public function handle(RoleProfileTask $task): void
    {
        RoleProfile::whileDraft($task->role_profile_id, fn () => $task->delete());
    }
}
