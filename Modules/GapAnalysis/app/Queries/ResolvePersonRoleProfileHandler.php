<?php

namespace Modules\GapAnalysis\Queries;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Campaign\Enums\ParticipantStatus;
use Modules\Campaign\Models\CampaignParticipant;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;

class ResolvePersonRoleProfileHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): ?RoleProfile
    {
        /** @var ResolvePersonRoleProfileQuery $query */
        $roleProfileId = AppraisalAssignment::query()
            ->where('subject_person_id', $query->personId)
            ->latest('created_at')
            ->value('role_profile_id');

        if ($roleProfileId !== null) {
            $roleProfile = RoleProfile::find($roleProfileId);
            if ($roleProfile !== null) {
                return $roleProfile;
            }
        }

        $positionId = Membership::query()
            ->where('person_id', $query->personId)
            ->where('status', MembershipStatus::Active->value)
            ->whereNotNull('position_id')
            ->value('position_id');

        if ($positionId === null) {
            $positionId = CampaignParticipant::query()
                ->where('person_id', $query->personId)
                ->whereNotIn('status', [ParticipantStatus::Withdrawn->value])
                ->whereNotNull('target_position_id')
                ->latest('invited_at')
                ->value('target_position_id');
        }

        if ($positionId === null) {
            return null;
        }

        return RoleProfile::query()
            ->where('job_position_id', $positionId)
            ->where('status', RoleProfileStatus::Active->value)
            ->latest('effective_from')
            ->first();
    }
}
