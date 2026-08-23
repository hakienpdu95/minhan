<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryInterface;
use Modules\Appraisal\Models\AppraisalCycle;

class ResolveSubjectRoleProfileQuery implements QueryInterface
{
    public function __construct(
        public readonly AppraisalCycle $cycle,
        public readonly string $subjectPersonId,
    ) {}
}
