<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Appraisal\Services\CompetencyScorer;
use Modules\GapAnalysis\Enums\GapCategory;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;
use Modules\Twin\Support\TwinOverview;

class GetSubjectCycleScoreMatrixHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): array
    {
        /** @var GetSubjectCycleScoreMatrixQuery $query */
        $cycle = $query->cycle;
        $person = $query->person;

        $roleProfileId = $cycle->assignments()
            ->where('subject_person_id', $person->id)
            ->whereNotNull('role_profile_id')
            ->value('role_profile_id');

        $roleProfile = $roleProfileId !== null ? RoleProfile::find($roleProfileId) : null;

        $competencyTargets = $roleProfile !== null
            ? RoleProfileCompetency::query()
                ->where('role_profile_id', $roleProfile->id)
                ->with('competency')
                ->get()
                ->keyBy('competency_id')
            : collect();

        $results = AppraisalCriterionResult::query()
            ->whereHas('form', function ($q) use ($cycle, $person) {
                $q->where('status', AppraisalFormStatus::Completed->value)
                    ->whereHas('assignment', function ($q2) use ($cycle, $person) {
                        $q2->where('cycle_id', $cycle->id)->where('subject_person_id', $person->id);
                    });
            })
            ->with(['competency', 'proficiencyLevel', 'form.assignment', 'resultEvidences.mapping.evidence.verification'])
            ->get();

        $scorer = app(CompetencyScorer::class);

        $rows = $results->groupBy('competency_id')->map(function ($rowsForCompetency) use ($competencyTargets, $scorer) {
            // Phiếu theo khung khác không trộn chung thang điểm: chỉ lấy khung của phiếu chốt gần nhất, như Bản sao số.
            $frameworkId       = $rowsForCompetency->sortByDesc(fn ($r) => $r->form->updated_at)->first()->form->framework_version_id;
            $rowsForCompetency = $rowsForCompetency->filter(fn ($r) => $r->form->framework_version_id === $frameworkId);
            $need              = $competencyTargets->get($rowsForCompetency->first()->competency_id);

            $awaiting = false;
            try {
                $rule     = $scorer->ruleFor($frameworkId, mustBeInForce: false);
                $awaiting = ! $scorer->countsAny($rule, $rowsForCompetency);
                ['score' => $finalScore, 'confidence' => $confidence] = $scorer->score($rule, $rowsForCompetency);
            } catch (\DomainException) {
                $finalScore = $confidence = null; // khung chưa có quy tắc dùng được thì chưa có điểm tổng hợp
            }
            $level = $finalScore === null ? null : (int) floor($finalScore); // lẻ thì lấy cấp dưới, như Bản sao số

            return [
                'competency'  => $rowsForCompetency->first()->competency,
                'need'        => $need,
                'by_method'   => collect(AssessmentMethod::cases())->mapWithKeys(fn (AssessmentMethod $m) => [$m->value => $rowsForCompetency
                    ->filter(fn ($r) => $r->form->assignment->assessment_method === $m)->map(fn ($r) => $r->is_insufficient_data ? 'Chưa đủ căn cứ' : TwinOverview::levelLabel((int) $r->numeric_score))->values()]),
                'final_score' => $finalScore,
                'level'       => $level,
                'confidence'  => $confidence,
                'awaiting'    => $awaiting,
                'category'    => $awaiting || $need === null ? null : GapCategory::classify($rowsForCompetency->contains->citesInvalidEvidence(), $level, $need->min_level, $need->target_level),
            ];
        })->sortBy('competency.name')->values();

        return ['roleProfile' => $roleProfile, 'rows' => $rows];
    }
}
