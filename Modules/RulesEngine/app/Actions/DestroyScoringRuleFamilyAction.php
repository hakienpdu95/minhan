<?php

namespace Modules\RulesEngine\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RulesEngine\Models\ScoringRuleFamily;

class DestroyScoringRuleFamilyAction
{
    use AsAction;

    public function handle(ScoringRuleFamily $family): string
    {
        $code = $family->code;
        DB::transaction(function () use ($family) {
            $family->delete();
            ActivityLogger::record('rules', 'family.deleted', $family, ['code' => $family->code]);
        });

        return $code;
    }
}
