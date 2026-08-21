<?php

namespace Modules\Campaign\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Campaign\Enums\ParticipantStatus;
use Modules\Campaign\Models\CampaignParticipant;

class RespondToInvitationAction
{
    use AsAction;

    public function handle(CampaignParticipant $participant, bool $accept, ?string $consentVersion = null): CampaignParticipant
    {
        if ($participant->status !== ParticipantStatus::Invited) {
            throw new \DomainException('Lời mời này đã được phản hồi hoặc không còn hiệu lực.');
        }

        $participant->update([
            'status'          => $accept ? ParticipantStatus::Accepted->value : ParticipantStatus::Withdrawn->value,
            'responded_at'    => now(),
            'consented_at'    => $accept ? now() : null,
            'consent_version' => $accept ? $consentVersion : null,
        ]);

        return $participant;
    }
}
