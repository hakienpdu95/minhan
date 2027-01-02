<?php

namespace Modules\Organization\Services;

use App\Enums\MembershipStatus;
use App\Enums\RoleEnum;
use App\Models\Membership;
use App\Models\MembershipHrDetail;
use App\Models\Person;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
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

                $membership = $this->upsertMembership($person, $organization, $orgRole, $member->joined_at ?? now(), $options['position_id'] ?? null);

                MembershipHrDetail::updateOrCreate(
                    ['membership_id' => $membership->id],
                    [
                        'hr_status'  => MemberStatus::Active->value,
                        'department' => $options['department'] ?? null,
                        'left_at' => null, 'exit_reason' => null, 'exit_initiated_by' => null,
                        'effective_left_at' => null, 'offboarded_at' => null, 'late_offboard_gap_days' => null,
                        'auto_suspended_at' => null,
                    ]
                );

                $this->reconcileIndividualRole($user, $organization);

                return $member;
            });
        });
    }

    /**
     * Người lao động chưa có tài khoản: chỉ tạo tư cách thành viên, không tạo dòng organization_members (bảng đó bắt buộc có tài khoản).
     * $reference là mã giấy xác nhận của đơn vị. Gọi lại cho người đã là thành viên thì chỉ đổi vị trí.
     */
    public function joinWithoutAccount(Person $person, Organization $organization, string $reference, ?User $actor = null, ?string $positionId = null): Membership
    {
        return DB::transaction(function () use ($person, $organization, $reference, $actor, $positionId) {
            $person = Person::whereKey($person->canonical()->id)->lockForUpdate()->firstOrFail();
            if ($person->user_id !== null) {
                throw new DomainException('Người này đã có tài khoản. Hãy thêm vào đơn vị ở mục Tài khoản.');
            }
            $current    = Membership::where('person_id', $person->id)->where('organization_id', $organization->id)->activeNow()->first();
            $membership = $this->upsertMembership($person, $organization, MemberRole::Member, $current?->effective_from ?? now(), $positionId);
            MembershipHrDetail::updateOrCreate(['membership_id' => $membership->id], ['hr_status' => MemberStatus::Active->value, 'left_at' => null, 'exit_reason' => null, 'effective_left_at' => null, 'offboarded_at' => null]);
            $person->update(['is_independent' => false]);
            ActivityLogger::record('organization', 'member.added_without_account', $membership, ['actor_id' => $actor?->id, 'person_id' => $person->id, 'reference' => $reference]);

            return $membership;
        });
    }

    /**
     * Gán hoặc đổi vị trí của nhiều người đang thuộc đơn vị, có tài khoản hay không. Chỉ đổi vị trí đang giữ: kết quả, phiếu, bản tổng hợp và đơn
     * đã có đều ghi vị trí của riêng chúng nên không đổi theo. Vị trí cũ và mới nằm trong nhật ký. Không đụng vai trò, cấp bậc hay ngày vào đơn vị.
     *
     * @param  list<string>  $personIds
     * @param  ?string  $positionId  null = bỏ vị trí
     * @return int số người thật sự đổi
     */
    public function assignPosition(array $personIds, Organization $organization, ?string $positionId, User $actor): int
    {
        return DB::transaction(function () use ($personIds, $organization, $positionId, $actor) {
            $rows = Membership::whereIn('person_id', $personIds)->where('organization_id', $organization->id)->activeNow()->orderBy('id')->lockForUpdate()->get();
            if ($rows->pluck('person_id')->unique()->count() !== count(array_unique($personIds))) {
                throw new DomainException('Có người không còn thuộc đơn vị. Tải lại danh sách rồi chọn lại.');
            }
            $changed = $rows->reject(fn (Membership $row) => $row->position_id === $positionId);
            foreach ($changed as $row) {
                $from = $row->position_id;
                $row->update(['position_id' => $positionId]);
                ActivityLogger::record('organization', 'member.position_changed', $row, ['actor_id' => $actor->id, 'person_id' => $row->person_id, 'from' => $from, 'to' => $positionId]);
            }

            return $changed->pluck('person_id')->unique()->count();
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
        $roleAtExit = $user->getRoleNames()->first();

        MembershipWriteGuard::runUnguarded(fn () => parent::deactivate($user, $org, $options));

        $this->closeMembership($user, $org, MembershipStatus::Terminated, [
            'hr_status'         => MemberStatus::Inactive->value,
            'left_at'           => now(),
            'effective_left_at' => now(),
            'offboarded_at'     => now(),
            'late_offboard_gap_days' => 0,
            'exit_reason'       => $options['reason'] ?? 'resigned',
            'exit_initiated_by' => $options['initiated_by'] ?? 'hr',
            'role_at_exit'      => $roleAtExit,
        ]);
    }

    public function deactivateLate(OrganizationMember $member, Carbon $effectiveLeftAt, string $exitReason = 'resigned'): void
    {
        $user = $member->user;
        $organization = $member->organization;
        $roleAtExit = $user->getRoleNames()->first();
        $offboardedAt = now();
        $gapDays = (int) $effectiveLeftAt->diffInDays($offboardedAt);

        MembershipWriteGuard::runUnguarded(fn () => parent::deactivateLate($member, $effectiveLeftAt, $exitReason));

        $this->closeMembership($user, $organization, MembershipStatus::Terminated, [
            'hr_status'              => MemberStatus::Inactive->value,
            'left_at'                => $effectiveLeftAt,
            'effective_left_at'      => $effectiveLeftAt,
            'offboarded_at'          => $offboardedAt,
            'late_offboard_gap_days' => $gapDays,
            'exit_reason'            => $exitReason,
            'exit_initiated_by'      => 'hr',
            'role_at_exit'           => $roleAtExit,
        ]);
    }

    public function suspend(OrganizationMember $member): void
    {
        $user = $member->user;
        $organization = $member->organization;

        MembershipWriteGuard::runUnguarded(fn () => parent::suspend($member));

        $this->closeMembership($user, $organization, MembershipStatus::Expired, [
            'hr_status'         => MemberStatus::Suspended->value,
            'auto_suspended_at' => now(),
        ]);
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

    private function closeMembership(User $user, Organization $organization, MembershipStatus $status, array $hrFields = []): void
    {
        $person = Person::where('user_id', $user->id)->first();

        if (! $person) {
            return;
        }

        $memberships = Membership::where('person_id', $person->id)
            ->where('organization_id', $organization->id)
            ->where('status', MembershipStatus::Active->value)
            ->get();

        foreach ($memberships as $membership) {
            $membership->update(['status' => $status->value, 'effective_to' => now()]);

            if (! empty($hrFields)) {
                MembershipHrDetail::updateOrCreate(['membership_id' => $membership->id], $hrFields);
            }
        }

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
