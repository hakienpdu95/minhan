<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Appraisal\Services\CompetencyScorer;
use Modules\CompetencyFramework\Models\CompetencyVersion;
use Modules\GapAnalysis\Enums\GapCategory;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileCompetency;

class GetSubjectCycleScoreMatrixHandler implements QueryHandlerInterface
{
    /** Chờ chốt, rồi bắt buộc mà chưa đạt, rồi phần còn lại. */
    private static function rank(array $row): int
    {
        return match (true) {
            $row['pending']                                                       => 0,
            (bool) $row['need']?->is_mandatory && $row['category'] !== GapCategory::Met => 1,
            (bool) $row['need']?->is_mandatory                                    => 2,
            default                                                               => 3,
        };
    }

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
                $q->whereIn('status', [AppraisalFormStatus::Completed, AppraisalFormStatus::Submitted])
                    ->whereHas('assignment', function ($q2) use ($cycle, $person) {
                        $q2->where('cycle_id', $cycle->id)->where('subject_person_id', $person->id);
                    });
            })
            ->with(['competency', 'proficiencyLevel', 'criterion', 'form.assignment.assessor', 'resultEvidences.mapping.evidence.verification'])
            ->get();

        $scorer   = app(CompetencyScorer::class);
        // Tiêu chí lấy từ đúng phiên bản khung đã dùng để chấm.
        $versions = $results->pluck('form.framework_version_id')->unique()->mapWithKeys(fn ($id) => [$id => CompetencyVersion::query()->whereIn('competency_id', $results->pluck('competency_id')->unique())
            ->whereHas('frameworkCompetencies', fn ($q) => $q->where('framework_version_id', $id))->with('proficiencyLevels.criteria')->get()->keyBy('competency_id')]);

        $rows = $results->groupBy('competency_id')->map(function ($rowsForCompetency) use ($competencyTargets, $scorer, $versions) {
            // Phiếu theo khung khác không trộn chung thang điểm: chỉ lấy khung của phiếu chốt gần nhất, như Bản sao số.
            $frameworkId       = $rowsForCompetency->sortByDesc(fn ($r) => $r->form->updated_at)->first()->form->framework_version_id;
            $rowsForCompetency = $rowsForCompetency->filter(fn ($r) => $r->form->framework_version_id === $frameworkId);
            $need              = $competencyTargets->get($rowsForCompetency->first()->competency_id);
            $sources           = $rowsForCompetency->sortBy(fn ($r) => array_search($r->form->assignment->assessment_method, AssessmentMethod::cases(), true))->values();
            // Phiếu mới nộp chỉ để xem trước khi chốt, chưa tính vào kết quả.
            $rowsForCompetency = $rowsForCompetency->filter(fn ($r) => $r->form->status === AppraisalFormStatus::Completed);
            $pending           = $rowsForCompetency->isEmpty();

            $awaiting = false;
            try {
                $rule     = $scorer->ruleFor($frameworkId, mustBeInForce: false);
                $awaiting = ! $pending && ! $scorer->countsAny($rule, $rowsForCompetency);
                ['score' => $finalScore, 'confidence' => $confidence] = $scorer->score($rule, $rowsForCompetency);
            } catch (\DomainException) {
                $finalScore = $confidence = null; // khung chưa có quy tắc dùng được thì chưa có điểm tổng hợp
            }
            $level = $finalScore === null ? null : (int) floor($finalScore); // lẻ thì lấy cấp dưới, như Bản sao số

            return [
                'competency'  => $sources->first()->competency,
                'need'        => $need,
                'sources'     => $sources,
                'levels'      => $versions[$frameworkId]->get($sources->first()->competency_id)?->proficiencyLevels->keyBy('level_value') ?? collect(),
                'final_score' => $finalScore,
                'level'       => $level,
                'confidence'  => $confidence,
                'awaiting'    => $awaiting,
                'pending'     => $pending,
                'category'    => $awaiting || $pending || $need === null ? null : GapCategory::classify($rowsForCompetency->contains->citesInvalidEvidence(), $level, $need->min_level, $need->target_level),
            ];
        })->sortBy([fn ($a, $b) => self::rank($a) <=> self::rank($b), fn ($a, $b) => strcoll((string) $a['competency']?->name, (string) $b['competency']?->name)])->values();

        return [
            'rows'    => $rows,
            // Năng lực bắt buộc mà chưa phiếu nào trong đợt chấm; đợt đánh giá lại chỉ chấm năng lực đã học nên không nêu.
            'missing' => $cycle->training_order_id !== null ? collect() : $competencyTargets->where('is_mandatory', true)->whereNotIn('competency_id', $rows->pluck('competency.id'))->map(fn ($need) => $need->competency?->name ?? $need->competency_label)->values(),
        ];
    }
}
