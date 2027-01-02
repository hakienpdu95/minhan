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
use Modules\User\Support\SystemRoles;

class UpdateUserAction
{
    use AsAction;

    public function __construct(private readonly MembershipSyncService $membershipSyncService)
    {
    }

    public function handle(User $user, UpdateUserData $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $previousRoles = SystemRoles::of($user);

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
                    : $this->deriveOrgRole($data->roles());

                $this->membershipSyncService->join(
                    $user,
                    $organization,
                    $orgRole,
                    ['department' => $data->department, 'position_id' => $data->position_id]
                );
            } else {
                $this->membershipSyncService->ensurePerson($user);
            }

            SystemRoles::sync($user, $data->roles());
            SyncUserAreasAction::run($user, $data->system_role, $data->ward_codes, $data->zone_ids);

            $roles = SystemRoles::of($user);
            if ($previousRoles !== $roles) {
                event(new UserRoleAssigned($user, implode(', ', $roles)));
            }

            return $user;
        });
    }

    private function deriveOrgRole(array $roles): MemberRole
    {
        return array_intersect($roles, [RoleEnum::BusinessAdmin->value, RoleEnum::SystemAdmin->value]) !== []
            ? MemberRole::Admin
            : MemberRole::Member;
    }
}
