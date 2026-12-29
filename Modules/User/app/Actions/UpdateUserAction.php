<?php

namespace Modules\User\Actions;

use App\Enums\AccountLifecycleStatus;
use App\Enums\RoleEnum;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Organization\Services\MembershipSyncService;
use Modules\Organization\Enums\MemberRole;
use Modules\User\Data\UpdateUserData;
use Modules\User\Events\UserRoleAssigned;
use Spatie\Permission\PermissionRegistrar;

class UpdateUserAction
{
    use AsAction;

    public function __construct(private readonly MembershipSyncService $membershipSyncService)
    {
    }

    public function handle(User $user, UpdateUserData $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $previousRole = $user->getRoleNames()->first();

            $updateData = [
                'name'            => $data->name,
                'email'           => $data->email,
                'organization_id' => $data->organization_id,
                'status'          => $data->is_active
                    ? AccountLifecycleStatus::Active->value
                    : AccountLifecycleStatus::Suspended->value,
            ];

            if (! empty($data->password)) {
                $updateData['password'] = Hash::make($data->password);
            }

            $user->fill($updateData)->save();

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
            $user->syncRoles([$data->system_role]);
            setPermissionsTeamId($prevTeamId);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            SyncUserAreasAction::run($user, $data->system_role, $data->ward_codes, $data->zone_ids);

            if ($previousRole !== $data->system_role) {
                event(new UserRoleAssigned($user, $data->system_role));
            }

            return $user;
        });
    }

    private function deriveOrgRole(string $systemRole): MemberRole
    {
        return in_array($systemRole, [RoleEnum::BusinessAdmin->value, RoleEnum::SystemAdmin->value], true)
            ? MemberRole::Admin
            : MemberRole::Member;
    }
}
