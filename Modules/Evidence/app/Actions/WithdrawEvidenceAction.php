<?php

namespace Modules\Evidence\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Twin\Actions\HandleEvidenceRevocationAction;

/** Chủ minh chứng tự thu hồi: minh chứng và file vẫn còn, Bản sao số đã dùng nó được gắn cảnh báo. */
class WithdrawEvidenceAction
{
    use AsAction;

    public function handle(Evidence $evidence, User $owner, string $reason): void
    {
        DB::transaction(function () use ($evidence, $owner, $reason) {
            $verification = $evidence->verification()->lockForUpdate()->first();
            $from         = $verification?->verification_status;
            if (! $from?->isWithdrawable()) {
                throw new \DomainException('Minh chứng chưa kiểm tra xong, hoặc đã bị từ chối, thu hồi, hết hạn nên không thu hồi được.');
            }

            // Giữ nguyên người và ngày xác minh trước đó; ai thu hồi thì xem ở lịch sử trạng thái.
            $verification->update(['verification_status' => EvidenceVerificationStatus::Revoked->value]);
            $evidence->stateTransitions()->create([
                'from_status'       => $from->value,
                'to_status'         => EvidenceVerificationStatus::Revoked->value,
                'transitioned_by'   => $owner->id,
                'transition_reason' => $reason,
                'transitioned_at'   => now(),
            ]);

            app(HandleEvidenceRevocationAction::class)->handle($evidence);
            ActivityLogger::record('evidence', 'withdrawn', $evidence, ['from' => $from->value]);
        });
    }
}
