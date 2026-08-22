<?php

namespace Modules\RulesEngine\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RulesEngine\Data\StoreScoringRuleVersionData;
use Modules\RulesEngine\Enums\ScoringRuleVersionStatus;
use Modules\RulesEngine\Models\ScoringRuleFamily;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class StoreScoringRuleVersionAction
{
    use AsAction;

    public function handle(ScoringRuleFamily $family, StoreScoringRuleVersionData $data): ScoringRuleVersion
    {
        return $family->versions()->create([
            'version_number'      => $family->nextMajorVersion(),
            'rule_template_code'  => $data->rule_template_code->value,
            'status'              => ScoringRuleVersionStatus::Draft->value,
            'effective_from'      => $data->effective_from,
            'effective_to'        => $data->effective_to,
        ]);
    }
}
