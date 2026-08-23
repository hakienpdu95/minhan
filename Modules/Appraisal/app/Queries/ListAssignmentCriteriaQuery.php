<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryInterface;
use Modules\Appraisal\Models\AppraisalAssignment;

class ListAssignmentCriteriaQuery implements QueryInterface
{
    public function __construct(
        public readonly AppraisalAssignment $assignment,
    ) {}
}
