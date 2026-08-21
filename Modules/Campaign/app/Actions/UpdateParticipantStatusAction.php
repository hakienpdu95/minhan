<?php

namespace Modules\Campaign\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Campaign\Enums\ParticipantStatus;
use Modules\Campaign\Models\CampaignParticipant;

class UpdateParticipantStatusAction
{
    use AsAction;

    public function handle(CampaignParticipant $participant, ParticipantStatus $target): CampaignParticipant
    {
        if (! $participant->status->canTransitionTo($target)) {
            throw new \DomainException(
                "Không thể chuyển trạng thái từ '{$participant->status->label()}' sang '{$target->label()}'."
            );
        }

        $participant->update([
            'status'       => $target->value,
            'completed_at' => $target === ParticipantStatus::Completed ? now() : $participant->completed_at,
        ]);

        return $participant;
    }
}
