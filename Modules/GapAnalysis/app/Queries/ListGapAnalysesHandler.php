<?php

namespace Modules\GapAnalysis\Queries;

use App\Enums\MembershipStatus;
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
            ->when($query->organizationId !== null, function ($q) use ($query) {
                $q->whereHas('person.memberships', function ($q2) use ($query) {
                    $q2->where('organization_id', $query->organizationId)
                        ->where('status', MembershipStatus::Active->value);
                });
            })
            ->orderByDesc('analyzed_at')
            ->get();
    }
}
