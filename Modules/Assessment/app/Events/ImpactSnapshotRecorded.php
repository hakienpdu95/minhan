<?php

namespace Modules\Assessment\Events;

use Modules\Assessment\Models\AiImpactSnapshot;

class ImpactSnapshotRecorded
{
    public function __construct(
        public readonly AiImpactSnapshot $snapshot,
    ) {}
}
