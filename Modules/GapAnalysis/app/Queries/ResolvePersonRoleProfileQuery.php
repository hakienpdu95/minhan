<?php

namespace Modules\GapAnalysis\Queries;

use App\Shared\Contracts\QueryInterface;

class ResolvePersonRoleProfileQuery implements QueryInterface
{
    public function __construct(
        public readonly string $personId,
        public readonly ?string $organizationId = null, // null = đơn vị bất kỳ
    ) {}
}
