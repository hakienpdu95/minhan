<?php

namespace Modules\Twin\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Modules\RoleProfile\Models\RoleProfileCompetency;
use Modules\Twin\Models\TwinSnapshotInput;

class GetTargetLevelHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): ?RoleProfileCompetency
    {
        /** @var GetTargetLevelQuery $query */
        $node = $query->node;
        $currentSnapshot = $node->currentSnapshot;

        if ($currentSnapshot === null) {
            return null;
        }

        $roleProfileId = TwinSnapshotInput::query()
            ->where('snapshot_id', $currentSnapshot->id)
            ->with('criterionResult.form.assignment')
            ->get()
            ->map(fn (TwinSnapshotInput $input) => $input->criterionResult?->form?->assignment?->role_profile_id)
            ->filter()
            ->first();

        if ($roleProfileId === null) {
            return null;
        }

        return RoleProfileCompetency::query()
            ->where('role_profile_id', $roleProfileId)
            ->where('competency_id', $node->competency_id)
            ->first();
    }
}
