<?php

namespace Modules\Evidence\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Evidence\Models\Evidence;

class ListEvidencesHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListEvidencesQuery $query */

        return Evidence::query()
            ->with(['files.scans', 'source', 'verification'])
            ->where('person_id', $query->personId)
            ->latest('received_at')
            ->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}
