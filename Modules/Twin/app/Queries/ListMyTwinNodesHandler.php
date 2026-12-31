<?php

namespace Modules\Twin\Queries;

use App\Models\Person;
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
            ->whereIn('person_id', Person::groupOf($query->personId))->official()
            ->with(['organization', 'competency', 'currentSnapshot.proficiencyLevel']);

        if ($query->search !== null && $query->search !== '') {
            $q->whereHas('competency', fn ($c) => $c->where('name', 'like', '%' . $query->search . '%'));
        }

        $q->orderBy($sortField, $sortDir);

        return $q->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}
