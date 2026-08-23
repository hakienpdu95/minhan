<?php

namespace Modules\Twin\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Twin\Models\TwinSnapshot;

class VerifySnapshotHashAction
{
    use AsAction;

    public function handle(TwinSnapshot $snapshot): bool
    {
        $inputIds = $snapshot->inputs()->pluck('reference_id')->sort()->values();

        $recomputed = hash('sha256', implode('|', [
            $snapshot->state_node_id,
            ...$inputIds->all(),
            $snapshot->scoring_rule_version_id,
        ]));

        return hash_equals($snapshot->snapshot_hash, $recomputed);
    }
}
