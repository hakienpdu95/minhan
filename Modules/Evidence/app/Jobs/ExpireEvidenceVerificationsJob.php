<?php

namespace Modules\Evidence\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\EvidenceVerification;
use Modules\Twin\Actions\HandleEvidenceRevocationAction;
use RuntimeException;
use Throwable;

class ExpireEvidenceVerificationsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Mỗi minh chứng một giao dịch: một dòng lỗi không chặn các dòng khác, nhưng cuối cùng vẫn báo lỗi để người vận hành biết. */
    public function handle(): void
    {
        $failed = 0;
        $this->due()->select('id')->chunkById(100, function ($verifications) use (&$failed) {
            foreach ($verifications as $verification) {
                try {
                    DB::transaction(fn () => $this->expire($verification->id));
                } catch (Throwable $e) {
                    report($e);
                    $failed++;
                }
            }
        });
        if ($failed > 0) {
            throw new RuntimeException("Có {$failed} minh chứng hết hạn chưa chuyển trạng thái được, xem nhật ký lỗi.");
        }
    }

    private function expire(string $id): void
    {
        $verification = $this->due()->whereKey($id)->lockForUpdate()->first();
        if ($verification === null) {
            return; // vừa được gia hạn hoặc thu hồi
        }
        $evidence   = $verification->evidence;
        $fromStatus = $verification->verification_status->value;
        $verification->update(['verification_status' => EvidenceVerificationStatus::Expired->value]);
        $evidence->stateTransitions()->create([
            'from_status'       => $fromStatus,
            'to_status'         => EvidenceVerificationStatus::Expired->value,
            'transitioned_by'   => null,
            'transition_reason' => 'Quá hạn hiệu lực ' . $verification->expiry_date->format('d/m/Y'),
            'transitioned_at'   => now(),
        ]);
        $flagged = app(HandleEvidenceRevocationAction::class)->handle($evidence); // gắn cảnh báo vào Bản sao số đang dựa trên minh chứng này
        ActivityLogger::record('evidence', 'verification.expired', $evidence, ['from' => $fromStatus, 'automatic' => true, 'flagged_snapshots' => $flagged->count()]);
    }

    private function due(): Builder
    {
        return EvidenceVerification::query()
            ->whereIn('verification_status', [EvidenceVerificationStatus::Verified->value, EvidenceVerificationStatus::PartiallyVerified->value])
            ->where('expiry_date', '<', today())
            ->whereHas('evidence');
    }
}
