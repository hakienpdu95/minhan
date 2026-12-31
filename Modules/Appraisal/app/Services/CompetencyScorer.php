<?php

namespace Modules\Appraisal\Services;

use Illuminate\Database\Eloquent\Collection;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RulesEngine\Engine\RuleExecutor;
use Modules\RulesEngine\Models\ScoringRuleVersion;

/** Nơi duy nhất biến các điểm thành phần của một năng lực thành điểm tổng hợp; màn hình điểm và Bản sao số cùng dùng. */
class CompetencyScorer
{
    public function __construct(private readonly RuleExecutor $executor) {}

    /** Quy tắc của đúng khung năng lực đã dùng để chấm, không lấy quy tắc hiệu lực bất kỳ. Chỉ xem lại đợt cũ thì quy tắc đã thu hồi vẫn dùng được. */
    public function ruleFor(string $frameworkVersionId, bool $mustBeInForce = true): ScoringRuleVersion
    {
        $framework = CompetencyFramework::with('scoringRuleVersion.definitions')->findOrFail($frameworkVersionId);
        $rule      = $framework->scoringRuleVersion;

        return match (true) {
            $rule === null                         => throw new \DomainException("Khung năng lực {$framework->code} {$framework->version} chưa gắn quy tắc chấm điểm."),
            $mustBeInForce && ! $rule->isInForce() => throw new \DomainException("Quy tắc {$rule->version_number} gắn với khung {$framework->code} {$framework->version} chưa có hiệu lực hoặc đã hết hiệu lực."),
            default                                => $rule,
        };
    }

    /** Trong các dòng chấm có dòng nào thuộc nguồn được tính điểm không, kể cả dòng "chưa đủ dữ liệu". Chỉ có tự đánh giá với trọng số 0 thì không. */
    public function countsAny(ScoringRuleVersion $rule, Collection $rows): bool
    {
        $rows->loadMissing('form.assignment');

        return $rows->isNotEmpty() && $this->executor->execute($rule, $rows->map(fn (AppraisalCriterionResult $row) => [
            'id' => $row->id, 'score' => 0.0, 'source' => $row->form->assignment->assessment_method->value,
        ])->values()->all())['score'] !== null;
    }

    /** Phần của mỗi nguồn chấm khi đủ các nguồn, cộng lại bằng 1; 0 là chỉ để tham khảo. @return array<string, float> theo AssessmentMethod */
    public function sourceShares(string $frameworkVersionId): array
    {
        return $this->executor->execute($this->ruleFor($frameworkVersionId, mustBeInForce: false),
            array_map(fn (AssessmentMethod $m) => ['id' => $m->value, 'score' => 0.0, 'source' => $m->value], AssessmentMethod::cases()))['weights'];
    }

    /** Phiếu này có được tính vào kết quả không, theo quy tắc của khung. */
    public function counts(AppraisalForm $form): bool
    {
        return $this->countsAny($this->ruleFor($form->framework_version_id, mustBeInForce: false), $form->criterionResults()->get());
    }

    /**
     * @param  Collection<int, AppraisalCriterionResult>  $rows  các dòng chấm của một người, một năng lực, một khung
     * @return array{score: ?float, confidence: ?int, weights: array<string, float>} score null = chưa đủ dữ liệu
     */
    public function score(ScoringRuleVersion $rule, Collection $rows): array
    {
        $valid = $rows->reject(fn (AppraisalCriterionResult $row) => $row->is_insufficient_data);
        if ($valid->isEmpty()) {
            return ['score' => null, 'confidence' => null, 'weights' => []];
        }

        $valid->loadMissing('form.assignment');
        $result = $this->executor->execute($rule, $valid->map(fn (AppraisalCriterionResult $row) => [
            'id'     => $row->id,
            'score'  => (float) $row->numeric_score,
            'source' => $row->form->assignment->assessment_method->value,
        ])->values()->all());

        return [
            // Làm tròn trước khi xếp cấp độ: 0,1 + 0,2 + 0,7 của số thực có thể ra 2,9999999 và tụt mất một cấp.
            'score'      => $result['score'] === null ? null : round($result['score'], 2),
            'confidence' => $result['score'] === null ? null : $valid->filter(fn ($row) => $result['weights'][$row->id] > 0)->min('confidence_level'),
            'weights'    => $result['weights'],
        ];
    }
}
