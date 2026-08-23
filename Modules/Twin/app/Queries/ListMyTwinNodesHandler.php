<?php

namespace Modules\Twin\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Twin\Models\TwinStateNode;

class ListMyTwinNodesHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var ListMyTwinNodesQuery $query */

        return TwinStateNode::query()
            ->where('person_id', $query->personId)
            ->with(['competency', 'currentSnapshot.proficiencyLevel'])
            ->get();
    }
}
