<?php

namespace Modules\Twin\Queries;

use App\Shared\Contracts\QueryInterface;

class ListMyTwinNodesQuery implements QueryInterface
{
    public function __construct(
        public readonly string $personId,
        public readonly int $page = 1,
        public readonly int $perPage = 25,
        public readonly string $sortField = 'created_at',
        public readonly string $sortDir = 'desc',
        public readonly ?string $search = null,
    ) {}
}
