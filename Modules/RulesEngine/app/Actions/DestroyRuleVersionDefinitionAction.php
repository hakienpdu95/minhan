<?php

namespace Modules\RulesEngine\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RulesEngine\Models\RuleVersionDefinition;

class DestroyRuleVersionDefinitionAction
{
    use AsAction;

    public function handle(RuleVersionDefinition $definition): void
    {
        $definition->delete();
    }
}
