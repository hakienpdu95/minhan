<?php

namespace Modules\RulesEngine\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RulesEngine\Data\StoreScoringRuleFamilyData;
use Modules\RulesEngine\Models\ScoringRuleFamily;

class StoreScoringRuleFamilyAction
{
    use AsAction;

    public function handle(StoreScoringRuleFamilyData $data): ScoringRuleFamily
    {
        return DB::transaction(function () use ($data) {
            $family = ScoringRuleFamily::create([
                'code'        => $data->code,
                'name'        => $data->name,
                'description' => $data->description,
            ]);
            ActivityLogger::record('rules', 'family.created', $family, ['code' => $family->code]);

            return $family;
        });
    }
}
