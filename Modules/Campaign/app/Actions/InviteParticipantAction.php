<?php

namespace Modules\Campaign\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Assessment\Services\MembershipSyncService;
use Modules\Campaign\Data\InviteParticipantData;
use Modules\Campaign\Enums\ParticipantStatus;
use Modules\Campaign\Models\CampaignParticipant;
use Modules\Campaign\Models\PilotCampaign;
use Modules\Campaign\Notifications\CampaignInvitationNotification;

class InviteParticipantAction
{
    use AsAction;

    public function __construct(private readonly MembershipSyncService $membershipSyncService)
    {
    }

    public function handle(PilotCampaign $campaign, InviteParticipantData $data): CampaignParticipant
    {
        $invitedUser = User::where('email', $data->email)->firstOrFail();

        if ($campaign->organization_id !== null && $invitedUser->organization_id !== $campaign->organization_id) {
            throw new \DomainException('Người này không thuộc tổ chức đang chủ trì chiến dịch.');
        }

        return DB::transaction(function () use ($campaign, $invitedUser, $data) {
            $person = $this->membershipSyncService->ensurePerson($invitedUser);

            $participant = CampaignParticipant::create([
                'campaign_id'         => $campaign->id,
                'person_id'           => $person->id,
                'target_position_id'  => $data->target_position_id,
                'status'              => ParticipantStatus::Invited->value,
                'invited_at'          => now(),
            ]);

            $invitedUser->notify(new CampaignInvitationNotification($participant));

            return $participant;
        });
    }
}
