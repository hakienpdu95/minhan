<?php

namespace Modules\Appraisal\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Models\AppraisalCycle;

class DestroyAppraisalCycleAction
{
    use AsAction;

    public function handle(AppraisalCycle $cycle): string
    {
        $name = $cycle->name;
        DB::transaction(function () use ($cycle) {
            $cycle->delete();
            ActivityLogger::record('appraisal', 'cycle.deleted', $cycle);
        });

        return $name;
    }
}
