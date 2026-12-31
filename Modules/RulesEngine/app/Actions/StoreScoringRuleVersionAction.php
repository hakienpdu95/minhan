<?php

namespace Modules\RulesEngine\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RulesEngine\Data\StoreScoringRuleVersionData;
use Modules\RulesEngine\Enums\ScoringRuleVersionStatus;
use Modules\RulesEngine\Models\ScoringRuleFamily;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class StoreScoringRuleVersionAction
{
    use AsAction;

    public function handle(ScoringRuleFamily $family, StoreScoringRuleVersionData $data): ScoringRuleVersion
    {
        return DB::transaction(function () use ($family, $data) {
            $version = $family->versions()->create([
                'version_number'      => $family->nextMajorVersion(),
                'rule_template_code'  => $data->rule_template_code->value,
                'status'              => ScoringRuleVersionStatus::Draft->value,
                'effective_from'      => $data->effective_from,
                'effective_to'        => $data->effective_to,
            ]);
            ActivityLogger::record('rules', 'version.created', $version, ['family' => $family->code, 'version' => $version->version_number]);

            return $version;
        });
    }
}
