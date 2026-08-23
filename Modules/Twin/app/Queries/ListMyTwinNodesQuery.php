<?php

namespace Modules\Twin\Queries;

use App\Shared\Contracts\QueryInterface;

class ListMyTwinNodesQuery implements QueryInterface
{
    public function __construct(
        public readonly string $personId,
    ) {}
}
