<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Appraisal\Services\CompetencyScorer;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;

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

        $scorer = app(CompetencyScorer::class);

        $rows = $results->groupBy('competency_id')->map(function ($rowsForCompetency) use ($competencyTargets, $scorer) {
            // Phiếu theo khung khác không trộn chung thang điểm: chỉ lấy khung của phiếu chốt gần nhất, như Bản sao số.
            $frameworkId       = $rowsForCompetency->sortByDesc(fn ($r) => $r->form->updated_at)->first()->form->framework_version_id;
            $rowsForCompetency = $rowsForCompetency->filter(fn ($r) => $r->form->framework_version_id === $frameworkId);

            $competency = $rowsForCompetency->first()->competency;
            $targetLevel = $competencyTargets->get($rowsForCompetency->first()->competency_id)?->target_level;

            $selfRow = $rowsForCompetency->first(fn ($r) => $r->form->assignment->assessment_method === AssessmentMethod::Self);
            $assessorRows = $rowsForCompetency->reject(fn ($r) => $r->form->assignment->assessment_method === AssessmentMethod::Self);
            $assessorRow = $assessorRows->first();

            $awaiting = false;
            try {
                $rule     = $scorer->ruleFor($frameworkId, mustBeInForce: false);
                $awaiting = ! $scorer->countsAny($rule, $rowsForCompetency);
                ['score' => $finalScore, 'confidence' => $confidence] = $scorer->score($rule, $rowsForCompetency);
            } catch (\DomainException) {
                $finalScore = $confidence = null; // khung chưa có quy tắc dùng được thì chưa có điểm tổng hợp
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
                'status'         => $awaiting ? ['label' => 'Chờ quản lý hoặc chuyên gia chấm', 'badge' => 'badge-info'] : $this->classify($gap),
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
