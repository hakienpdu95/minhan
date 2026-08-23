<?php

namespace Modules\RulesEngine\Engine;

use Modules\RulesEngine\Enums\RuleTemplateCode;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class RuleExecutor
{
    public function execute(ScoringRuleVersion $version, array $inputs): array
    {
        if ($inputs === []) {
            throw new \DomainException('Không có điểm thành phần nào để tính toán.');
        }

        return match ($version->rule_template_code) {
            RuleTemplateCode::SimpleAverage => $this->simpleAverage($inputs),
            RuleTemplateCode::WeightedAverage => throw new \DomainException(
                'Template weighted_average chưa có nơi cấu hình trọng số theo nguồn — chưa hỗ trợ.'
            ),
        };
    }

    private function simpleAverage(array $inputs): array
    {
        $count = count($inputs);
        $weight = 1 / $count;

        $weights = [];
        $sum = 0.0;
        foreach ($inputs as $input) {
            $sum += $input['score'];
            $weights[$input['id']] = $weight;
        }

        return [
            'score'   => $sum / $count,
            'weights' => $weights,
        ];
    }
}
