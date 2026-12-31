<?php

namespace Modules\Evidence\Queries;

use App\Models\User;
use App\Shared\Contracts\QueryInterface;

class ListPendingVerificationsQuery implements QueryInterface
{
    public function __construct(
        public readonly User $reviewer,
        public readonly int $page = 1,
        public readonly int $perPage = 25,
    ) {}
}
