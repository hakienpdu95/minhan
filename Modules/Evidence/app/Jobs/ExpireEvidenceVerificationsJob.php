<?php

namespace Modules\Evidence\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\EvidenceVerification;

class ExpireEvidenceVerificationsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(): void
    {
        EvidenceVerification::query()
            ->where('verification_status', EvidenceVerificationStatus::Verified->value)
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '<', today())
            ->with('evidence')
            ->chunkById(100, function ($verifications) {
                foreach ($verifications as $verification) {
                    $fromStatus = $verification->verification_status->value;

                    $verification->update([
                        'verification_status' => EvidenceVerificationStatus::Expired->value,
                    ]);

                    $verification->evidence->stateTransitions()->create([
                        'from_status'       => $fromStatus,
                        'to_status'         => EvidenceVerificationStatus::Expired->value,
                        'transitioned_by'   => null,
                        'transition_reason' => 'Tự động hết hiệu lực theo expiry_date',
                        'transitioned_at'   => now(),
                    ]);
                }
            });
    }
}
