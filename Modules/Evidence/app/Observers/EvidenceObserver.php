<?php

namespace Modules\Evidence\Observers;

use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\Evidence;

class EvidenceObserver
{
    public function updated(Evidence $evidence): void
    {
        if (! $evidence->wasChanged('intake_status')) {
            return;
        }

        if ($evidence->intake_status !== EvidenceIntakeStatus::FormatChecked) {
            return;
        }

        if ($evidence->verification()->exists()) {
            return;
        }

        $evidence->verification()->create([
            'verification_status' => EvidenceVerificationStatus::Pending->value,
        ]);

        $evidence->stateTransitions()->create([
            'from_status'      => null,
            'to_status'        => EvidenceVerificationStatus::Pending->value,
            'transitioned_by'  => null,
            'transitioned_at'  => now(),
        ]);
    }
}
