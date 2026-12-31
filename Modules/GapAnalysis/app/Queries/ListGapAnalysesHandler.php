<?php

namespace Modules\GapAnalysis\Queries;

use App\Models\Person;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\GapAnalysis\Enums\GapAnalysisStatus;
use Modules\GapAnalysis\Models\GapAnalysis;

class ListGapAnalysesHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var ListGapAnalysesQuery $query */

        return GapAnalysis::query()
            ->where('status', GapAnalysisStatus::Draft->value)
            ->with(['person', 'roleProfile.jobPosition', 'items'])
            ->when($query->personId !== null, fn ($q) => $q->whereIn('person_id', Person::groupOf($query->personId)), fn ($q) => $q->consented()) // chính chủ luôn xem được của mình
            ->when($query->organizationId !== null, function ($q) use ($query) {
                $q->whereRelation('roleProfile', 'organization_id', $query->organizationId)->whereHas('person', fn ($p) => $p->activeIn($query->organizationId));
            })
            ->when($query->personIds !== null, fn ($q) => $q->whereIn('person_id', $query->personIds))
            ->orderByDesc('analyzed_at')
            ->get();
    }
}
