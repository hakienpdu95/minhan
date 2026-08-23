<?php

namespace Modules\Twin\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Twin\Models\TwinStateNode;

class ListMyTwinNodesHandler implements QueryHandlerInterface
{
    private const SORTABLE = ['created_at'];

    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListMyTwinNodesQuery $query */

        $sortField = in_array($query->sortField, self::SORTABLE, true) ? $query->sortField : 'created_at';
        $sortDir   = $query->sortDir === 'asc' ? 'asc' : 'desc';

        $q = TwinStateNode::query()
            ->where('person_id', $query->personId)
            ->with(['competency', 'currentSnapshot.proficiencyLevel']);

        if ($query->search !== null && $query->search !== '') {
            $q->whereHas('competency', fn ($c) => $c->where('name', 'like', '%' . $query->search . '%'));
        }

        $q->orderBy($sortField, $sortDir);

        return $q->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}
