<?php

namespace Modules\Appraisal\Queries;

use App\Models\Membership;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Support\Collection;

class ListEligibleSubjectsHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var ListEligibleSubjectsQuery $query */

        return Membership::query()
            ->where('organization_id', $query->cycle->organization_id)
            ->activeNow()
            ->with('person')
            ->get()
            ->map(fn (Membership $m) => [
                'person_id'          => $m->person_id,
                'name'               => $m->person->full_name,
                'target_position_id' => null,
            ]);
    }
}
