<?php

namespace Modules\Twin\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Twin\Enums\TwinSnapshotStatus;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinSnapshotInput;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Models\TwinUpdateEvent;
use Modules\Twin\Support\SnapshotHash;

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
            $flagged = $current->replicate(['snapshot_hash'])->fill([
                'predecessor_snapshot_id' => $current->id,
                'version_number'          => $current->version_number + 1,
                'trigger_event_id'        => $event->id,
                'has_invalidated_inputs'  => true,
                'hash_version'            => SnapshotHash::VERSION,
            ]);
            $inputs = $current->inputs()->get()->toBase()->map(fn (TwinSnapshotInput $input) => $input->replicate(['snapshot_id']));

            $flagged->snapshot_hash = SnapshotHash::of($flagged, $inputs, $current->snapshot_hash);
            $flagged->save();
            $flagged->inputs()->saveMany($inputs);

            $current->update(['status' => TwinSnapshotStatus::Superseded->value]);
            $node->update(['current_snapshot_id' => $flagged->id]);

            ActivityLogger::record('twin', 'snapshot.flagged', $flagged, ['person_id' => $node->person_id, 'competency_id' => $node->competency_id, 'version' => $flagged->version_number, 'event' => $event->event_type]);

            return $flagged;
        });
    }
}
