<?php

namespace Modules\Twin\Queries;

use App\Enums\MembershipStatus;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Twin\Models\TwinStateNode;

class ListTwinNodesHandler implements QueryHandlerInterface
{
    private const SORTABLE = ['created_at', 'person_name'];

    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListTwinNodesQuery $query */

        $sortField = in_array($query->sortField, self::SORTABLE, true) ? $query->sortField : 'created_at';
        $sortDir   = $query->sortDir === 'asc' ? 'asc' : 'desc';

        $q = TwinStateNode::query()
            ->select('twin_state_nodes.*')
            ->with(['person', 'competency', 'currentSnapshot.proficiencyLevel']);

        if ($query->organizationId !== null) {
            $q->whereHas('person.memberships', function ($q2) use ($query) {
                $q2->where('organization_id', $query->organizationId)
                    ->where('status', MembershipStatus::Active->value);
            });
        }

        if ($query->search !== null && $query->search !== '') {
            $term = '%' . $query->search . '%';
            $q->where(function ($sub) use ($term) {
                $sub->whereHas('person', fn ($p) => $p->where('full_name', 'like', $term))
                    ->orWhereHas('competency', fn ($c) => $c->where('name', 'like', $term));
            });
        }

        if ($sortField === 'person_name') {
            $q->leftJoin('persons as sort_person', 'twin_state_nodes.person_id', '=', 'sort_person.id')
                ->orderBy('sort_person.full_name', $sortDir);
        } else {
            $q->orderBy('twin_state_nodes.' . $sortField, $sortDir);
        }

        return $q->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}
