<?php

namespace Modules\Twin\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Twin\Enums\TwinSnapshotStatus;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinSnapshotInput;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Models\TwinUpdateEvent;

class FlagInvalidatedSnapshotAction
{
    use AsAction;

    public function handle(TwinStateNode $node, TwinUpdateEvent $event): ?TwinSnapshot
    {
        $current = $node->currentSnapshot;

        if ($current === null || $current->has_invalidated_inputs) {
            return null;
        }

        return DB::transaction(function () use ($node, $current, $event) {
            $flagged = TwinSnapshot::create([
                'state_node_id'           => $node->id,
                'predecessor_snapshot_id' => $current->id,
                'version_number'          => $current->version_number + 1,
                'trigger_event_id'        => $event->id,
                'framework_version_id'    => $current->framework_version_id,
                'scoring_rule_version_id' => $current->scoring_rule_version_id,
                'proficiency_level_id'    => $current->proficiency_level_id,
                'numeric_score'           => $current->numeric_score,
                'confidence_level'        => $current->confidence_level,
                'snapshot_hash'           => $current->snapshot_hash,
                'has_invalidated_inputs'  => true,
                'status'                  => TwinSnapshotStatus::Active->value,
            ]);

            foreach ($current->inputs()->get() as $input) {
                TwinSnapshotInput::create([
                    'snapshot_id'          => $flagged->id,
                    'input_type'           => $input->input_type,
                    'reference_id'         => $input->reference_id,
                    'contribution_weight'  => $input->contribution_weight,
                ]);
            }

            $current->update(['status' => TwinSnapshotStatus::Superseded->value]);
            $node->update(['current_snapshot_id' => $flagged->id]);

            return $flagged;
        });
    }
}
