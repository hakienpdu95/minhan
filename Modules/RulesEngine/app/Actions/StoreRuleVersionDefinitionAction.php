<?php

namespace Modules\RulesEngine\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RulesEngine\Data\StoreRuleVersionDefinitionData;
use Modules\RulesEngine\Models\RuleVersionDefinition;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class StoreRuleVersionDefinitionAction
{
    use AsAction;

    public function handle(ScoringRuleVersion $ruleVersion, StoreRuleVersionDefinitionData $data): RuleVersionDefinition
    {
        return $ruleVersion->definitions()->create([
            'variable_code' => $data->variable_code,
            'variable_name' => $data->variable_name,
            'data_type'     => $data->data_type,
            'is_required'   => $data->is_required,
            'value'         => $data->value,
        ]);
    }
}
