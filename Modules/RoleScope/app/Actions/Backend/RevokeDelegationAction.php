<?php

namespace Modules\RoleScope\Actions\Backend;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleScope\Enums\DelegationStatus;
use Modules\RoleScope\Models\Delegation;

class RevokeDelegationAction
{
    use AsAction;

    public function handle(Delegation $delegation): Delegation
    {
        $delegation->update([
            'status'     => DelegationStatus::Revoked->value,
            'revoked_at' => now(),
        ]);

        activity()->performedOn($delegation)->log('delegation_revoked');

        return $delegation;
    }
}
