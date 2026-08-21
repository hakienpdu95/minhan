<?php

namespace Modules\Campaign\Queries;

use App\Shared\Contracts\QueryInterface;

class ListParticipantsQuery implements QueryInterface
{
    public function __construct(
        public readonly int $campaignId,
        public readonly int $page = 1,
        public readonly int $perPage = 25,
        public readonly ?string $status = null,
    ) {}
}
