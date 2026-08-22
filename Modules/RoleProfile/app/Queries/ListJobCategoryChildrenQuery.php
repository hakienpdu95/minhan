<?php

namespace Modules\RoleProfile\Queries;

use App\Shared\Contracts\QueryInterface;

class ListJobCategoryChildrenQuery implements QueryInterface
{
    public function __construct(
        public readonly ?int $parentId = null,
        public readonly ?string $search = null,
    ) {}
}
