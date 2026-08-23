<?php

namespace Modules\Twin\Queries;

use App\Enums\MembershipStatus;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Twin\Models\TwinStateNode;

class ListTwinNodesHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var ListTwinNodesQuery $query */

        return TwinStateNode::query()
            ->with(['person', 'competency', 'currentSnapshot.proficiencyLevel'])
            ->when($query->organizationId !== null, function ($q) use ($query) {
                $q->whereHas('person.memberships', function ($q2) use ($query) {
                    $q2->where('organization_id', $query->organizationId)
                        ->where('status', MembershipStatus::Active->value);
                });
            })
            ->get();
    }
}
