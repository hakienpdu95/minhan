<?php

namespace Modules\Appraisal\Queries;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Support\Collection;
use Modules\Campaign\Enums\ParticipantStatus;
use Modules\Campaign\Models\CampaignParticipant;

class ListEligibleSubjectsHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var ListEligibleSubjectsQuery $query */

        if ($query->cycle->campaign_id !== null) {
            return CampaignParticipant::query()
                ->where('campaign_id', $query->cycle->campaign_id)
                ->where('status', ParticipantStatus::Active->value)
                ->with('person')
                ->get()
                ->map(fn (CampaignParticipant $p) => [
                    'person_id'          => $p->person_id,
                    'name'               => $p->person->full_name,
                    'target_position_id' => $p->target_position_id,
                ]);
        }

        return Membership::query()
            ->where('organization_id', $query->cycle->organization_id)
            ->where('status', MembershipStatus::Active->value)
            ->with('person')
            ->get()
            ->map(fn (Membership $m) => [
                'person_id'          => $m->person_id,
                'name'               => $m->person->full_name,
                'target_position_id' => null,
            ]);
    }
}
