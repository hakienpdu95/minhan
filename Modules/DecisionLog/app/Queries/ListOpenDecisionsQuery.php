<?php

namespace Modules\DecisionLog\Queries;

use App\Shared\Contracts\QueryInterface;

class ListOpenDecisionsQuery implements QueryInterface
{
    public function __construct(
        public readonly ?string $registerSource = null, // system | iam | comp
        public readonly ?string $priorityBand   = null, // sprint_0 | phase_1 | phase_2 | before_pilot | sau_core
        public readonly ?string $status         = null, // open | decided | superseded
        public readonly ?string $search         = null, // code hoặc question
        public readonly string  $sortField      = 'priority_band',
        public readonly string  $sortDir        = 'asc',
    ) {}
}
