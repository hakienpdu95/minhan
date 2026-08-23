<?php

namespace Modules\Twin\Queries;

use App\Shared\Contracts\QueryInterface;

class ListTwinNodesQuery implements QueryInterface
{
    public function __construct(
        public readonly ?string $organizationId = null,
    ) {}
}
