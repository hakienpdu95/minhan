<?php

namespace Modules\RulesEngine\Engine;

use Modules\RulesEngine\Enums\RuleTemplateCode;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class RuleExecutor
{
    /**
     * @param  list<array{id: string, score: float, source: string}>  $inputs  source là nguồn chấm: self, manager, expert
     * @return array{score: ?float, weights: array<string, float>} weights cộng lại bằng 1; score null khi mọi nguồn đều có trọng số 0
     */
    public function execute(ScoringRuleVersion $version, array $inputs): array
    {
        if ($inputs === []) {
            throw new \DomainException('Không có điểm thành phần nào để tính toán.');
        }

        $raw = match ($version->rule_template_code) {
            RuleTemplateCode::SimpleAverage   => array_fill_keys(array_column($inputs, 'id'), 1.0),
            RuleTemplateCode::WeightedAverage => $this->sourceWeights($version, $inputs),
        };

        $total = array_sum($raw);
        if ($total <= 0) {
            return ['score' => null, 'weights' => $raw];
        }

        return [
            'score'   => array_sum(array_map(fn (array $input) => $input['score'] * $raw[$input['id']], $inputs)) / $total,
            'weights' => array_map(fn (float $weight) => $weight / $total, $raw),
        ];
    }

    /** Trọng số thuộc về nguồn chấm: hai quản lý cùng chấm thì chia đôi phần của nguồn quản lý, không được tính gấp đôi. */
    private function sourceWeights(ScoringRuleVersion $version, array $inputs): array
    {
        $values = $version->definitions->whereNotNull('value')->pluck('value', 'variable_code');
        $counts = array_count_values(array_column($inputs, 'source'));

        $weights = [];
        foreach ($inputs as $input) {
            $value = $values->get(RuleTemplateCode::WEIGHT_PREFIX . $input['source'])
                ?? throw new \DomainException("Quy tắc {$version->version_number} chưa khai trọng số cho nguồn chấm \"{$input['source']}\".");
            $weights[$input['id']] = (float) $value / $counts[$input['source']];
        }

        return $weights;
    }
}
