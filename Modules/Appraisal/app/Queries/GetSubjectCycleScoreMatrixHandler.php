<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;
use Modules\RulesEngine\Engine\RuleExecutor;
use Modules\RulesEngine\Enums\ScoringRuleVersionStatus;
use Modules\RulesEngine\Models\ScoringRuleVersion;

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
            ->with(['competency', 'proficiencyLevel', 'form.assignment'])
            ->get();

        $ruleVersion = ScoringRuleVersion::query()
            ->where('status', ScoringRuleVersionStatus::Active->value)
            ->first();

        $rows = $results->groupBy('competency_id')->map(function ($rowsForCompetency) use ($competencyTargets, $ruleVersion) {
            $competency = $rowsForCompetency->first()->competency;
            $targetLevel = $competencyTargets->get($rowsForCompetency->first()->competency_id)?->target_level;

            $selfRow = $rowsForCompetency->first(fn ($r) => $r->form->assignment->assessment_method === AssessmentMethod::Self);
            $assessorRows = $rowsForCompetency->reject(fn ($r) => $r->form->assignment->assessment_method === AssessmentMethod::Self);
            $assessorRow = $assessorRows->first();

            $validRows = $rowsForCompetency->reject(fn ($r) => $r->is_insufficient_data);

            $finalScore = null;
            $confidence = null;
            if ($validRows->isNotEmpty() && $ruleVersion !== null) {
                $result = app(RuleExecutor::class)->execute($ruleVersion, $validRows->map(fn ($r) => [
                    'id'    => $r->id,
                    'score' => (float) $r->numeric_score,
                ])->all());
                $finalScore = round($result['score'], 2);
                $confidence = $validRows->min('confidence_level');
            }

            $gap = ($finalScore !== null && $targetLevel !== null) ? round($finalScore - $targetLevel, 2) : null;

            return [
                'competency'     => $competency,
                'target_level'   => $targetLevel,
                'self_score'     => $selfRow?->is_insufficient_data ? null : $selfRow?->numeric_score,
                'assessor_score' => $assessorRow?->is_insufficient_data ? null : $assessorRow?->numeric_score,
                'assessor_notes' => $assessorRow?->assessor_notes ?? $selfRow?->assessor_notes,
                'final_score'    => $finalScore,
                'gap'            => $gap,
                'confidence'     => $confidence,
                'status'         => $this->classify($gap),
            ];
        })->values();

        $validGaps = $rows->pluck('final_score')->filter(fn ($s) => $s !== null);
        $overallScore = $validGaps->isNotEmpty() ? round($validGaps->avg(), 2) : null;

        $attainmentRows = $rows->filter(fn ($r) => $r['final_score'] !== null && $r['target_level'] !== null && $r['target_level'] > 0);
        $attainmentPct = $attainmentRows->isNotEmpty()
            ? (int) round($attainmentRows->avg(fn ($r) => min($r['final_score'] / $r['target_level'], 1)) * 100)
            : null;

        return [
            'roleProfile'    => $roleProfile,
            'rows'           => $rows,
            'overallScore'   => $overallScore,
            'attainmentPct'  => $attainmentPct,
        ];
    }

    private function classify(?float $gap): array
    {
        if ($gap === null) {
            return ['label' => 'Không đủ dữ liệu', 'badge' => 'badge-ghost'];
        }

        if ($gap >= 0) {
            return ['label' => 'Đạt yêu cầu', 'badge' => 'badge-success'];
        }

        if ($gap >= -1) {
            return ['label' => 'Gần đạt', 'badge' => 'badge-warning'];
        }

        return ['label' => 'Chưa đạt', 'badge' => 'badge-error'];
    }
}
