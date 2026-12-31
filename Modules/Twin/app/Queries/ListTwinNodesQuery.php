<?php

namespace Modules\Twin\Queries;

use App\Shared\Contracts\QueryInterface;

class ListTwinNodesQuery implements QueryInterface
{
    public function __construct(
        public readonly ?string $organizationId = null,
        public readonly int $page = 1,
        public readonly int $perPage = 25,
        public readonly string $sortField = 'created_at',
        public readonly string $sortDir = 'desc',
        public readonly ?string $search = null,
        /** @var list<string>|null null là không giới hạn */
        public readonly ?array $personIds = null,
    ) {}
}
