<?php

namespace Modules\Appraisal\Queries;

use App\Models\Person;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Support\Collection;
use Modules\CompetencyFramework\Models\CompetencyVersion;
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
            ->whereIn('person_id', Person::groupOf($assignment->subject_person_id))
            ->pluck('id');

        $roleProfileCompetencies = RoleProfileCompetency::query()
            ->where('role_profile_id', $assignment->role_profile_id)
            ->whereNotNull('competency_id')
            ->with('competency')
            ->get();

        // Tiêu chí phải lấy từ phiên bản năng lực nằm trong khung của phiếu, không lấy phiên bản hiệu lực bất kỳ.
        $versions = CompetencyVersion::query()
            ->whereHas('frameworkCompetencies', fn ($q) => $q->where('framework_version_id', $assignment->form?->framework_version_id))
            ->with('proficiencyLevels.criteria')->get()->keyBy('competency_id');
        $citedIds = $assignment->form?->criterionResults()->with('resultEvidences')->get()->flatMap->resultEvidences->pluck('mapping_id')->filter()->all() ?? [];

        return $roleProfileCompetencies->map(function (RoleProfileCompetency $rpc) use ($subjectEvidenceIds, $versions, $citedIds) {
            $currentVersion = $versions->get($rpc->competency_id);
            $criteria = ($currentVersion?->proficiencyLevels ?? collect())
                ->flatMap(fn ($level) => $level->criteria->map(fn (Criterion $criterion) => [
                    'criterion' => $criterion,
                    'level'     => $level,
                ]));

            $competencyMappings = EvidenceCriterionMapping::query()
                ->whereIn('criterion_id', $criteria->pluck('criterion.id'))
                ->whereIn('evidence_id', $subjectEvidenceIds)
                ->where('status', EvidenceCriterionMappingStatus::Confirmed->value)
                ->with(['evidence.verification', 'criterion.proficiencyLevel'])
                ->get()
                ->filter(fn (EvidenceCriterionMapping $mapping) => $mapping->evidence->isUsableForScoring() || in_array($mapping->id, $citedIds, true))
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
