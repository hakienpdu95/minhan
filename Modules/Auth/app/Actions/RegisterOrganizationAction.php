<?php

namespace Modules\Auth\Actions;

use App\Enums\RoleEnum;
use App\Models\User;
use Modules\ActivityLog\Core\ActivityLogger;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Assessment\Services\MembershipSyncService;
use Modules\Auth\Data\RegisterOrganizationData;
use Modules\Organization\Enums\MemberRole;

class RegisterOrganizationAction
{
    use AsAction;

    public function __construct(private readonly MembershipSyncService $membershipSyncService)
    {
    }

    public function handle(RegisterOrganizationData $data): User
    {
        return DB::transaction(function () use ($data): User {
            $organization = Organization::create([
                'name'     => $data->organization_name,
                'status'   => 'active',
                'settings' => [
                    'timezone' => 'Asia/Ho_Chi_Minh',
                    'locale'   => 'vi',
                ],
            ]);

            $user = User::create([
                'name'            => $data->name,
                'email'           => $data->email,
                'password'        => Hash::make($data->password),
                'organization_id' => $organization->id,
            ]);

            $organization->update(['owner_id' => $user->id]);

            setPermissionsTeamId($organization->id);
            $user->assignRole(RoleEnum::OrgManager->value);
            setPermissionsTeamId(null);

            $this->membershipSyncService->join($user, $organization, MemberRole::Owner);

            ActivityLogger::info('Auth', 'organization_registered', $organization, [
                'organization_id'   => $organization->id,
                'organization_name' => $organization->name,
                'owner_email'       => $user->email,
            ]);

            return $user;
        });
    }
}
