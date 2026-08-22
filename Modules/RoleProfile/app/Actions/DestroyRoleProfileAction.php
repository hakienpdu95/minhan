<?php

namespace Modules\RoleProfile\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Models\RoleProfile;

class DestroyRoleProfileAction
{
    use AsAction;

    public function handle(RoleProfile $roleProfile): string
    {
        $version = $roleProfile->version;
        $roleProfile->delete();

        return $version;
    }
}
