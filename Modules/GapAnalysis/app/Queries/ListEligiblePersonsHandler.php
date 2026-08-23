<?php

namespace Modules\GapAnalysis\Queries;

use App\Models\Membership;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Support\Collection;

class ListEligiblePersonsHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var ListEligiblePersonsQuery $query */

        return Membership::query()
            ->activeNow()
            ->when($query->organizationId !== null, fn ($q) => $q->where('organization_id', $query->organizationId))
            ->with('person')
            ->get()
            ->unique('person_id')
            ->map(fn (Membership $m) => [
                'person_id' => $m->person_id,
                'name'      => $m->person->full_name,
            ])
            ->values();
    }
}
