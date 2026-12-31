<?php

namespace Modules\Evidence\Actions;

use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Data\VerifyEvidenceData;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceVerification;
use Modules\Twin\Actions\HandleEvidenceRevocationAction;

class VerifyEvidenceAction
{
    use AsAction;

    private const INVALIDATING_STATUSES = ['revoked', 'expired'];

    public function handle(Evidence $evidence, Person $verifier, User $actor, VerifyEvidenceData $data): EvidenceVerification
    {
        if ($verifier->owns($evidence->person_id) || $evidence->submitted_by === $actor->id) {
            throw new \DomainException('Người cung cấp hoặc nộp minh chứng không được tự xác minh minh chứng đó.');
        }

        // Đánh dấu hết giá trị thì vẫn làm được sau khi rút đồng ý: việc đó chỉ bớt dữ liệu đang dùng.
        in_array($data->verification_status, self::INVALIDATING_STATUSES, true) || $evidence->assertConsent();

        return DB::transaction(function () use ($evidence, $verifier, $actor, $data) {
            // Khóa rồi mới kiểm tra: chủ minh chứng có thể thu hồi đúng lúc người đánh giá bấm duyệt.
            $verification = $evidence->verification()->lockForUpdate()->first();
            if ($evidence->isWithdrawnByOwner()) {
                throw new \DomainException('Chủ minh chứng đã thu hồi minh chứng này nên không xác minh lại được. Muốn dùng lại, chủ minh chứng phải nộp bản mới.');
            }
            $fromStatus   = $verification?->verification_status?->value;

            $verification = $evidence->verification()->updateOrCreate([], [
                'verifier_person_id'   => $verifier->id,
                'verification_method'  => $data->verification_method,
                'verification_status'  => $data->verification_status,
                'verified_at'          => now(),
                'expiry_date'          => $data->expiry_date,
                'internal_notes'       => $data->internal_notes,
            ]);

            $evidence->stateTransitions()->create([
                'from_status'       => $fromStatus,
                'to_status'         => $data->verification_status,
                'transitioned_by'   => $actor->id,
                'transition_reason' => $data->transition_reason,
                'transitioned_at'   => now(),
            ]);

            if (in_array($data->verification_status, self::INVALIDATING_STATUSES, true)
                && ! in_array($fromStatus, self::INVALIDATING_STATUSES, true)) {
                app(HandleEvidenceRevocationAction::class)->handle($evidence);
            }

            ActivityLogger::record('evidence', "verification.{$data->verification_status}", $evidence, ['from' => $fromStatus, 'method' => $data->verification_method, 'expiry_date' => $data->expiry_date]);

            return $verification;
        });
    }
}
