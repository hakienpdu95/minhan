<?php

namespace Modules\RulesEngine\Queries;

use App\Shared\Contracts\QueryInterface;

class ListScoringRuleFamiliesQuery implements QueryInterface
{
    public function __construct(
        public readonly int $page = 1,
        public readonly int $perPage = 25,
        public readonly ?string $search = null,
        public readonly string $sortField = 'code',
        public readonly string $sortDir = 'asc',
    ) {}
}
