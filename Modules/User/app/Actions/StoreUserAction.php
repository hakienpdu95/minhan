<?php

namespace Modules\User\Actions;

use App\Enums\AccountLifecycleStatus;
use App\Enums\RoleEnum;
use App\Models\User;
use App\Services\AccountLinker;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Organization\Services\MembershipSyncService;
use Modules\Organization\Enums\MemberRole;
use Modules\User\Data\StoreUserData;
use Modules\User\Events\UserCreated;
use Modules\User\Events\UserRoleAssigned;
use Modules\User\Notifications\WelcomeUserNotification;
use Spatie\Permission\PermissionRegistrar;

class StoreUserAction
{
    use AsAction;

    public function __construct(private readonly MembershipSyncService $membershipSyncService, private readonly AccountLinker $linker)
    {
    }

    /** $nationalId: số định danh cán bộ đã đối chiếu giấy tờ, chỉ để tìm người đã có hồ sơ. Đi riêng, không nằm trong $data, để không lọt vào nhật ký hay thông báo lỗi. */
    public function handle(StoreUserData $data, #[\SensitiveParameter] ?string $nationalId = null, ?User $actor = null): User
    {
        $this->guardAgainstConflict($data);

        $person = $nationalId === null || $actor === null ? null : $this->linker->find($nationalId, $data->organization_id, $data->name, $actor);

        return DB::transaction(function () use ($data, $person, $actor): User {
            $user = User::create([
                'name'            => $data->name,
                'email'           => $data->email,
                'password'        => Hash::make($data->password),
                'organization_id' => $data->organization_id,
                'status'          => $data->is_active
                    ? AccountLifecycleStatus::Active->value
                    : AccountLifecycleStatus::Suspended->value,
            ]);

            // Gắn trước khi tạo tư cách thành viên, nếu không ensurePerson sẽ tạo thêm một dòng người mới.
            $person && $this->linker->attach($person, $user, $actor);

            if ($data->organization_id !== null) {
                $organization = Organization::findOrFail($data->organization_id);
                $orgRole      = $data->org_role !== null
                    ? MemberRole::from($data->org_role)
                    : $this->deriveOrgRole($data->system_role);

                $this->membershipSyncService->join(
                    $user,
                    $organization,
                    $orgRole,
                    ['department' => $data->department, 'position_id' => $data->position_id]
                );
            } else {
                $this->membershipSyncService->ensurePerson($user);
            }

            $prevTeamId = getPermissionsTeamId();
            setPermissionsTeamId($data->organization_id);
            $user->assignRole($data->system_role);
            setPermissionsTeamId($prevTeamId);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            SyncUserAreasAction::run($user, $data->system_role, $data->ward_codes, $data->zone_ids);

            event(new UserCreated($user));
            event(new UserRoleAssigned($user, $data->system_role));

            if ($data->send_welcome_email) {
                $user->notify(new WelcomeUserNotification($data->password, $data->system_role));
            }

            if ($this->isGmailAddress($user->email)) {
                $user->sendEmailVerificationNotification();
            }

            return $user;
        });
    }

    private function isGmailAddress(string $email): bool
    {
        return Str::of($email)->lower()->afterLast('@')->is('gmail.com');
    }

    private function guardAgainstConflict(StoreUserData $data): void
    {
        $existing = User::where('email', $data->email)->first();

        if ($existing && $existing->organization_id !== $data->organization_id) {
            throw new \DomainException(
                'Email "' . $data->email . '" đã thuộc tổ chức khác. '
                . 'Hãy dùng chức năng mời để thêm user này vào tổ chức.'
            );
        }
    }

    private function deriveOrgRole(string $systemRole): MemberRole
    {
        return in_array($systemRole, [RoleEnum::BusinessAdmin->value, RoleEnum::SystemAdmin->value], true)
            ? MemberRole::Admin
            : MemberRole::Member;
    }
}
