<?php

namespace Modules\Appraisal\Queries;

use App\Models\Person;
use App\Shared\Contracts\QueryInterface;
use Modules\Appraisal\Models\AppraisalCycle;

class GetSubjectCycleScoreMatrixQuery implements QueryInterface
{
    public function __construct(
        public readonly AppraisalCycle $cycle,
        public readonly Person $person,
    ) {}
}
