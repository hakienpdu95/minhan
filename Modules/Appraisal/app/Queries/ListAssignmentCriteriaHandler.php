<?php

namespace Modules\Appraisal\Queries;

use App\Models\Person;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use App\Support\TwinConsent;
use Illuminate\Support\Collection;
use Modules\CompetencyFramework\Models\BaselineEvidenceRule;
use Modules\CompetencyFramework\Models\CompetencyVersion;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Models\RoleProfileCompetency;

class ListAssignmentCriteriaHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var ListAssignmentCriteriaQuery $query */
        $assignment = $query->assignment;

        $subjectEvidenceIds = Evidence::query()
            ->whereIn('person_id', Person::groupOf($assignment->subject_person_id))
            ->where('organization_id', $assignment->organizationId())
            ->tap(fn ($q) => TwinConsent::limit($q, 'evidences.person_id', 'evidences.organization_id'))
            ->pluck('id');

        $roleProfileCompetencies = RoleProfileCompetency::query()
            ->where('role_profile_id', $assignment->role_profile_id)
            ->whereNotNull('competency_id')
            ->when($assignment->competencyScope(), fn ($q, $ids) => $q->whereIn('competency_id', $ids))
            ->with('competency')
            ->get();

        // Tiêu chí phải lấy từ phiên bản năng lực nằm trong khung của phiếu, không lấy phiên bản hiệu lực bất kỳ.
        $versions = CompetencyVersion::query()
            ->whereHas('frameworkCompetencies', fn ($q) => $q->where('framework_version_id', $assignment->form?->framework_version_id))
            ->with('proficiencyLevels.criteria.baselineEvidenceRules')->get()->keyBy('competency_id');
        $citedIds = $assignment->form?->criterionResults()->with('resultEvidences')->get()->flatMap->resultEvidences->pluck('mapping_id')->filter()->all() ?? [];

        // Vị trí khối công chỉ hiện gợi ý khối công, doanh nghiệp cũng vậy; vị trí dùng chung thì hiện cả hai.
        $sector  = $assignment->roleProfile?->jobPosition?->sector_type ?? JobPositionSectorType::Common;
        $applies = fn (BaselineEvidenceRule $rule) => $sector === JobPositionSectorType::Common || in_array($rule->sector_type, [$sector, JobPositionSectorType::Common], true);

        return $roleProfileCompetencies->map(function (RoleProfileCompetency $rpc) use ($subjectEvidenceIds, $versions, $citedIds, $applies) {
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
                'suggestions'             => $criteria->groupBy(fn (array $item) => $item['level']->level_code)
                    ->map(fn (Collection $items) => $items->flatMap(fn (array $item) => $item['criterion']->baselineEvidenceRules)->filter($applies)->values())->filter->isNotEmpty(),
            ];
        });
    }
}
