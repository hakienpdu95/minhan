<?php

namespace Modules\Appraisal\Queries;

use App\Models\Membership;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Modules\Campaign\Enums\ParticipantStatus;
use Modules\Campaign\Models\CampaignParticipant;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;

class ResolveSubjectRoleProfileHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): array
    {
        /** @var ResolveSubjectRoleProfileQuery $query */
        $cycle    = $query->cycle;
        $personId = $query->subjectPersonId;

        $positionId = $this->resolvePositionId($cycle, $personId);

        if ($positionId === null) {
            return ['resolved' => null, 'reason' => 'no_position'];
        }

        $roleProfile = RoleProfile::query()
            ->where('job_position_id', $positionId)
            ->where('status', RoleProfileStatus::Active->value)
            ->with(['jobPosition', 'competencies.competency.versions.frameworkCompetencies.framework'])
            ->latest('effective_from')
            ->first();

        if ($roleProfile === null) {
            return ['resolved' => null, 'reason' => 'no_role_profile'];
        }

        $framework = $roleProfile->competencies
            ->flatMap(fn ($rpc) => $rpc->competency?->versions ?? collect())
            ->flatMap(fn ($version) => $version->frameworkCompetencies)
            ->map(fn ($fc) => $fc->framework)
            ->filter(fn ($framework) => $framework?->status === CompetencyFrameworkStatus::Active)
            ->sortByDesc('effective_from')
            ->first();

        return [
            'resolved' => [
                'role_profile_id'      => $roleProfile->id,
                'role_profile_label'   => ($roleProfile->jobPosition->name ?? '—') . ' (' . $roleProfile->version . ')',
                'framework_version_id' => $framework?->id,
                'framework_label'      => $framework ? ($framework->name . ' (' . $framework->version . ')') : null,
            ],
            'reason' => null,
        ];
    }

    private function resolvePositionId(\Modules\Appraisal\Models\AppraisalCycle $cycle, string $personId): ?string
    {
        if ($cycle->campaign_id !== null) {
            $positionId = CampaignParticipant::query()
                ->where('campaign_id', $cycle->campaign_id)
                ->where('person_id', $personId)
                ->whereNotNull('target_position_id')
                ->value('target_position_id');

            if ($positionId !== null) {
                return $positionId;
            }
        }

        $positionId = Membership::query()
            ->where('organization_id', $cycle->organization_id)
            ->where('person_id', $personId)
            ->activeNow()
            ->whereNotNull('position_id')
            ->value('position_id');

        if ($positionId !== null) {
            return $positionId;
        }

        return CampaignParticipant::query()
            ->where('person_id', $personId)
            ->whereNotIn('status', [ParticipantStatus::Withdrawn->value])
            ->whereNotNull('target_position_id')
            ->latest('invited_at')
            ->value('target_position_id');
    }
}
