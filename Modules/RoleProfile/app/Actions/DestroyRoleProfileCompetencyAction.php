<?php

namespace Modules\RoleProfile\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Models\RoleProfileCompetency;

class DestroyRoleProfileCompetencyAction
{
    use AsAction;

    public function handle(RoleProfileCompetency $competency): void
    {
        $competency->delete();
    }
}
