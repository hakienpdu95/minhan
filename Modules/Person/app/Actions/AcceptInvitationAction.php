<?php

namespace Modules\Person\Actions;

use App\Enums\AccountLifecycleStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Person\Enums\InvitationStatus;
use Modules\Person\Models\Invitation;

/**
 * SRS01-UC-05 bước "Người nhận xác minh kênh, đặt mật khẩu... Tài khoản chuyển
 * Active". Không dùng Fortify self-registration cho luồng này (xem GAP_ANALYSIS
 * §3.5) — user chỉ được tạo qua đây, bằng token invitation hợp lệ.
 */
class AcceptInvitationAction
{
    use AsAction;

    public function handle(string $plainToken, string $name, string $password): User
    {
        $tokenHash = hash('sha256', $plainToken);

        $invitation = Invitation::where('token_hash', $tokenHash)->first();

        if (!$invitation) {
            throw ValidationException::withMessages(['token' => 'Invitation không hợp lệ.']);
        }
        if ($invitation->status === InvitationStatus::Revoked) {
            throw ValidationException::withMessages(['token' => 'Invitation đã bị thu hồi. Vui lòng yêu cầu gửi lại.']);
        }
        if ($invitation->status !== InvitationStatus::Pending || $invitation->expires_at->isPast()) {
            throw ValidationException::withMessages(['token' => 'Invitation đã hết hạn hoặc đã được sử dụng.']);
        }

        return DB::transaction(function () use ($invitation, $name, $password) {
            $user = User::withoutGlobalScopes()->where('email', $invitation->email)->first();

            if (!$user) {
                $user = User::withoutGlobalScopes()->create([
                    'name'             => $name,
                    'email'            => $invitation->email,
                    'password'         => Hash::make($password),
                    'organization_id'  => $invitation->organization_id,
                    'lifecycle_status' => AccountLifecycleStatus::Active->value,
                    'email_verified_at' => now(),
                ]);
            } else {
                $user->update(['lifecycle_status' => AccountLifecycleStatus::Active->value]);
            }

            if ($invitation->proposed_role_id) {
                $role = \Spatie\Permission\Models\Role::find($invitation->proposed_role_id);
                if ($role) {
                    $user->assignRole($role);
                }
            }

            if ($invitation->person) {
                $invitation->person->update(['user_id' => $user->id]);
            }

            $invitation->update([
                'status'  => InvitationStatus::Accepted->value,
                'used_at' => now(),
            ]);

            return $user;
        });
    }
}
