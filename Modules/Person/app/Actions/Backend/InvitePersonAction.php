<?php

namespace Modules\Person\Actions\Backend;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Person\Data\Requests\InvitePersonData;
use Modules\Person\Enums\InvitationStatus;
use Modules\Person\Enums\PersonSource;
use Modules\Person\Models\Invitation;
use Modules\Person\Models\Person;

/**
 * SRS01-FR-ID-004 (GAP_ANALYSIS_v1.0.md §3.3 ID-03): tạo Person (nếu chưa có)
 * + invitation token one-time (chỉ lưu hash — SRS01-BR-016). Trả về plaintext
 * token 1 lần duy nhất cho caller gửi email — không lưu lại token thật.
 */
class InvitePersonAction
{
    use AsAction;

    private const TOKEN_TTL_HOURS = 72;

    /** @return array{invitation: Invitation, plain_token: string} */
    public function handle(InvitePersonData $data): array
    {
        return DB::transaction(function () use ($data) {
            $person = $data->person_id
                ? Person::findOrFail($data->person_id)
                : Person::create([
                    'legal_name' => $data->legal_name,
                    'email'      => $data->email,
                    'phone'      => $data->phone,
                    'source'     => PersonSource::Manual->value,
                    'created_by' => auth()->id(),
                ]);

            $plainToken = Str::random(64);

            $invitation = Invitation::create([
                'person_id'        => $person->id,
                'email'            => $data->email,
                'token_hash'       => hash('sha256', $plainToken),
                'proposed_role_id' => $data->proposed_role_id,
                'status'           => InvitationStatus::Pending->value,
                'expires_at'       => now()->addHours(self::TOKEN_TTL_HOURS),
                'invited_by'       => auth()->id(),
            ]);

            return ['invitation' => $invitation, 'plain_token' => $plainToken];
        });
    }
}
