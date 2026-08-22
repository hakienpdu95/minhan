<?php

namespace Modules\RulesEngine\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RulesEngine\Models\ScoringRuleFamily;

class DestroyScoringRuleFamilyAction
{
    use AsAction;

    public function handle(ScoringRuleFamily $family): string
    {
        $code = $family->code;
        $family->delete();

        return $code;
    }
}
