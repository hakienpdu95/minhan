<?php

namespace Modules\Person\Actions\Backend;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Person\Data\Requests\InvitePersonData;
use Modules\Person\Enums\InvitationStatus;
use Modules\Person\Models\Invitation;

class ResendInvitationAction
{
    use AsAction;

    /** @return array{invitation: \Modules\Person\Models\Invitation, plain_token: string} */
    public function handle(Invitation $old, RevokeInvitationAction $revoke, InvitePersonAction $invite): array
    {
        return DB::transaction(function () use ($old, $revoke, $invite) {
            if ($old->status === InvitationStatus::Pending) {
                $revoke->handle($old);
            }

            return $invite->handle(new InvitePersonData(
                person_id: $old->person_id,
                legal_name: $old->person?->legal_name ?? $old->email,
                email: $old->email,
                phone: $old->person?->phone,
                proposed_role_id: $old->proposed_role_id,
            ));
        });
    }
}
