<?php

namespace Modules\RulesEngine\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RulesEngine\Data\StoreRuleVersionDefinitionData;
use Modules\RulesEngine\Models\RuleVersionDefinition;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class StoreRuleVersionDefinitionAction
{
    use AsAction;

    public function handle(ScoringRuleVersion $ruleVersion, StoreRuleVersionDefinitionData $data): RuleVersionDefinition
    {
        return DB::transaction(function () use ($ruleVersion, $data) {
            $definition = $ruleVersion->definitions()->create([
                'variable_code' => $data->variable_code,
                'variable_name' => $data->variable_name,
                'data_type'     => $data->data_type,
                'is_required'   => $data->is_required,
                'value'         => $data->value,
            ]);
            ActivityLogger::record('rules', 'definition.created', $definition, $definition->only(['rule_version_id', 'variable_code', 'value']));

            return $definition;
        });
    }
}
