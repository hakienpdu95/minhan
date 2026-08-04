<?php

namespace Modules\Person\Actions\Backend;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Person\Enums\InvitationStatus;
use Modules\Person\Models\Invitation;

/** SRS01-FR-OPS-005: "Resend invitation phải revoke token trước". */
class RevokeInvitationAction
{
    use AsAction;

    public function handle(Invitation $invitation): Invitation
    {
        $invitation->update([
            'status'      => InvitationStatus::Revoked->value,
            'revoked_at'  => now(),
        ]);

        return $invitation;
    }
}
