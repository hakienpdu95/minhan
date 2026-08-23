<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryInterface;

class ListMyAppraisalFormsQuery implements QueryInterface
{
    public function __construct(
        public readonly string $assessorPersonId,
    ) {}
}
