<?php

namespace Modules\Evidence\Queries;

use App\Models\User;
use App\Shared\Contracts\QueryInterface;

class ListEvidencesQuery implements QueryInterface
{
    public function __construct(
        public readonly User $user,
        public readonly int $page = 1,
        public readonly int $perPage = 25,
        public readonly string $sortField = 'received_at',
        public readonly string $sortDir = 'desc',
        public readonly ?string $search = null,
        public readonly ?string $intakeStatus = null,
        public readonly ?string $verificationStatus = null,
        public readonly ?string $need = null,
    ) {}
}
