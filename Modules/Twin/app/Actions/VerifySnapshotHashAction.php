<?php

namespace Modules\Twin\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Support\SnapshotHash;

class VerifySnapshotHashAction
{
    use AsAction;

    public function handle(TwinSnapshot $snapshot): bool
    {
        $snapshot->loadMissing('predecessor');

        return hash_equals($snapshot->snapshot_hash, SnapshotHash::of($snapshot, $snapshot->inputs()->get(), $snapshot->predecessor?->snapshot_hash));
    }
}
