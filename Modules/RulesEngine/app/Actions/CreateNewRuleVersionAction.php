<?php

namespace Modules\RulesEngine\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RulesEngine\Enums\ScoringRuleVersionStatus;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class CreateNewRuleVersionAction
{
    use AsAction;

    public function handle(ScoringRuleVersion $ruleVersion): ScoringRuleVersion
    {
        return DB::transaction(function () use ($ruleVersion) {
            $newVersion = ScoringRuleVersion::create([
                'rule_family_id'     => $ruleVersion->rule_family_id,
                'version_number'     => $ruleVersion->nextMinorVersion(),
                'rule_template_code' => $ruleVersion->rule_template_code->value,
                'status'             => ScoringRuleVersionStatus::Draft->value,
                'effective_from'     => null,
                'effective_to'       => null,
            ]);

            foreach ($ruleVersion->definitions as $definition) {
                $newVersion->definitions()->create([
                    'variable_code' => $definition->variable_code,
                    'variable_name' => $definition->variable_name,
                    'data_type'     => $definition->data_type,
                    'is_required'   => $definition->is_required,
                    'value'         => $definition->value,
                ]);
            }

            ActivityLogger::record('rules', 'version.copied', $newVersion, ['from' => $ruleVersion->id, 'version' => $newVersion->version_number]);

            return $newVersion;
        });
    }
}
