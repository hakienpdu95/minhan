<?php

namespace Modules\RulesEngine\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RulesEngine\Models\RuleVersionDefinition;

class DestroyRuleVersionDefinitionAction
{
    use AsAction;

    public function handle(RuleVersionDefinition $definition): void
    {
        DB::transaction(function () use ($definition) {
            $definition->delete();
            ActivityLogger::record('rules', 'definition.deleted', $definition, $definition->only(['rule_version_id', 'variable_code', 'value']));
        });
    }
}
