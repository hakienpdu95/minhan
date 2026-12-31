<?php

namespace Modules\Twin\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Twin\Models\TwinSnapshot;

class GetTwinNodeTimelineHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var GetTwinNodeTimelineQuery $query */

        return TwinSnapshot::query()
            ->where('state_node_id', $query->node->id)
            ->with([
                'proficiencyLevel',
                'scoringRuleVersion',
                'triggerEvent',
                'inputs.criterionResult.form.assignment.assessor',
                'inputs.criterionResult.resultEvidences.mapping.evidence.verification',
            ])
            ->orderByDesc('version_number')
            ->get();
    }
}
