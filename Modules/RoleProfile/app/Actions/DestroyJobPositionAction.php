<?php

namespace Modules\RoleProfile\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Models\JobPosition;

class DestroyJobPositionAction
{
    use AsAction;

    public function handle(JobPosition $jobPosition): string
    {
        $name = $jobPosition->name;
        $jobPosition->delete();

        return $name;
    }
}
