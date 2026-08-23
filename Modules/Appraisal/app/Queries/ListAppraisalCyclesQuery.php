<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryInterface;

class ListAppraisalCyclesQuery implements QueryInterface
{
    public function __construct(
        public readonly ?string $organizationId = null,
        public readonly int $page = 1,
        public readonly int $perPage = 25,
        public readonly ?string $search = null,
        public readonly ?string $status = null,
        public readonly string $sortField = 'start_date',
        public readonly string $sortDir = 'desc',
    ) {}
}
