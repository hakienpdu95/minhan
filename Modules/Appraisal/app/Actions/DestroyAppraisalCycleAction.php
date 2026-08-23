<?php

namespace Modules\Appraisal\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Models\AppraisalCycle;

class DestroyAppraisalCycleAction
{
    use AsAction;

    public function handle(AppraisalCycle $cycle): string
    {
        $name = $cycle->name;
        $cycle->delete();

        return $name;
    }
}
