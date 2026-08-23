<?php

namespace Modules\Assessment\Services;

use App\Enums\MembershipStatus;
use App\Enums\RoleEnum;
use App\Models\Membership;
use App\Models\Person;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Organization\Enums\MemberRole;
use Modules\Organization\Enums\MemberStatus;
use Modules\Organization\Models\OrganizationMember;
use Modules\Organization\Support\MembershipWriteGuard;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class MembershipSyncService extends OrgMembershipService
{
    public function join(User $user, Organization $organization, MemberRole $orgRole, array $options = []): OrganizationMember
    {
        return DB::transaction(function () use ($user, $organization, $orgRole, $options) {
            return MembershipWriteGuard::runUnguarded(function () use ($user, $organization, $orgRole, $options) {
                $member = OrganizationMember::updateOrCreate(
                    ['organization_id' => $organization->id, 'user_id' => $user->id],
                    array_filter([
                        'role'       => $orgRole->value,
                        'joined_at'  => now(),
                        'status'     => MemberStatus::Active->value,
                        'department' => $options['department'] ?? null,
                    ], static fn ($v) => $v !== null)
                );

                $person = $this->ensurePerson($user);
                $person->update(['is_independent' => false]);

                $this->upsertMembership($person, $organization, $orgRole, $member->joined_at ?? now(), $options['position_id'] ?? null);

                $this->reconcileIndividualRole($user, $organization);

                return $member;
            });
        });
    }

    public function ensurePerson(User $user): Person
    {
        return Person::firstOrCreate(
            ['user_id' => $user->id],
            ['full_name' => $user->name, 'is_independent' => true]
        );
    }

    public function deactivate(User $user, Organization $org, array $options = []): void
    {
        MembershipWriteGuard::runUnguarded(fn () => parent::deactivate($user, $org, $options));

        $this->closeMembership($user, $org, MembershipStatus::Terminated);
    }

    public function deactivateLate(OrganizationMember $member, Carbon $effectiveLeftAt, string $exitReason = 'resigned'): void
    {
        $user = $member->user;
        $organization = $member->organization;

        MembershipWriteGuard::runUnguarded(fn () => parent::deactivateLate($member, $effectiveLeftAt, $exitReason));

        $this->closeMembership($user, $organization, MembershipStatus::Terminated);
    }

    public function suspend(OrganizationMember $member): void
    {
        $user = $member->user;
        $organization = $member->organization;

        MembershipWriteGuard::runUnguarded(fn () => parent::suspend($member));

        $this->closeMembership($user, $organization, MembershipStatus::Expired);
    }

    private function upsertMembership(
        Person $person,
        Organization $organization,
        MemberRole $orgRole,
        Carbon|string $effectiveFrom,
        ?string $positionId = null,
    ): Membership {
        $roleId = Role::whereNull('organization_id')->where('name', $orgRole->value)->value('id');

        $attributes = [
            'role_id'        => $roleId,
            'effective_from' => $effectiveFrom,
            'effective_to'   => null,
            'status'         => MembershipStatus::Active->value,
        ];

        if ($positionId !== null) {
            $attributes['position_id'] = $positionId;
        }

        return Membership::updateOrCreate(
            ['person_id' => $person->id, 'organization_id' => $organization->id],
            $attributes
        );
    }

    private function closeMembership(User $user, Organization $organization, MembershipStatus $status): void
    {
        $person = Person::where('user_id', $user->id)->first();

        if (! $person) {
            return;
        }

        Membership::where('person_id', $person->id)
            ->where('organization_id', $organization->id)
            ->where('status', MembershipStatus::Active->value)
            ->update(['status' => $status->value, 'effective_to' => now()]);

        $stillActive = Membership::where('person_id', $person->id)
            ->where('status', MembershipStatus::Active->value)
            ->exists();

        if (! $stillActive) {
            $person->update(['is_independent' => true]);
        }
    }

    private function reconcileIndividualRole(User $user, Organization $organization): void
    {
        if (! $user->hasRole(RoleEnum::Individual->value)) {
            return;
        }

        $prevTeamId = getPermissionsTeamId();

        setPermissionsTeamId(null);
        $user->removeRole(RoleEnum::Individual->value);

        setPermissionsTeamId($organization->id);
        $user->assignRole(RoleEnum::OrgManager->value);

        setPermissionsTeamId($prevTeamId);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
