<?php

namespace Modules\Evidence\Queries;

use App\Shared\Contracts\QueryInterface;

class ListEvidencesQuery implements QueryInterface
{
    public function __construct(
        public readonly string $personId,
        public readonly int $page = 1,
        public readonly int $perPage = 25,
    ) {}
}
