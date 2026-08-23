<?php

namespace Modules\GapAnalysis\Queries;

use App\Shared\Contracts\QueryInterface;

class ListEligiblePersonsQuery implements QueryInterface
{
    public function __construct(
        public readonly ?string $organizationId = null,
    ) {}
}
