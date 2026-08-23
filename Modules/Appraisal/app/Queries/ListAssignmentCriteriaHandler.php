<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Support\Collection;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\RoleProfile\Models\RoleProfileCompetency;

class ListAssignmentCriteriaHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var ListAssignmentCriteriaQuery $query */
        $assignment = $query->assignment;

        $subjectEvidenceIds = Evidence::query()
            ->where('person_id', $assignment->subject_person_id)
            ->pluck('id');

        $roleProfileCompetencies = RoleProfileCompetency::query()
            ->where('role_profile_id', $assignment->role_profile_id)
            ->whereNotNull('competency_id')
            ->with('competency.versions.proficiencyLevels.criteria')
            ->get();

        return $roleProfileCompetencies->map(function (RoleProfileCompetency $rpc) use ($subjectEvidenceIds) {
            $currentVersion = $rpc->competency->versions->firstWhere('status', 'active');
            $criteria = ($currentVersion?->proficiencyLevels ?? collect())
                ->flatMap(fn ($level) => $level->criteria->map(fn (Criterion $criterion) => [
                    'criterion' => $criterion,
                    'level'     => $level,
                ]));

            $competencyMappings = EvidenceCriterionMapping::query()
                ->whereIn('criterion_id', $criteria->pluck('criterion.id'))
                ->whereIn('evidence_id', $subjectEvidenceIds)
                ->where('status', EvidenceCriterionMappingStatus::Confirmed->value)
                ->with(['evidence', 'criterion.proficiencyLevel'])
                ->get()
                ->unique('evidence_id')
                ->values();

            return [
                'role_profile_competency' => $rpc,
                'criteria'                => $criteria,
                'competency_mappings'     => $competencyMappings,
            ];
        });
    }
}
