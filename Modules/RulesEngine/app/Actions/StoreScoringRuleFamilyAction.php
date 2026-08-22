<?php

namespace Modules\RulesEngine\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RulesEngine\Data\StoreScoringRuleFamilyData;
use Modules\RulesEngine\Models\ScoringRuleFamily;

class StoreScoringRuleFamilyAction
{
    use AsAction;

    public function handle(StoreScoringRuleFamilyData $data): ScoringRuleFamily
    {
        return ScoringRuleFamily::create([
            'code'        => $data->code,
            'name'        => $data->name,
            'description' => $data->description,
        ]);
    }
}
