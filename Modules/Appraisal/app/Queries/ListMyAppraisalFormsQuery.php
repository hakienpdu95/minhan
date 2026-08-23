<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryInterface;

class ListMyAppraisalFormsQuery implements QueryInterface
{
    public function __construct(
        public readonly string $assessorPersonId,
        public readonly int $page = 1,
        public readonly int $perPage = 25,
        public readonly string $sortField = 'created_at',
        public readonly string $sortDir = 'desc',
        public readonly ?string $search = null,
        public readonly ?string $status = null,
        public readonly ?string $assessmentMethod = null,
    ) {}
}
