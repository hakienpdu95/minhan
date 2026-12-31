<?php

namespace Modules\GapAnalysis\Queries;

use App\Shared\Contracts\QueryInterface;

class ListGapAnalysesQuery implements QueryInterface
{
    public function __construct(
        public readonly ?string $organizationId = null,
        public readonly ?string $personId = null,
        /** @var list<string>|null null là không giới hạn */
        public readonly ?array $personIds = null,
    ) {}
}
