<?php

namespace Modules\GapAnalysis\Queries;

use App\Models\Person;
use App\Models\Membership;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;

class ResolvePersonRoleProfileHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): ?RoleProfile
    {
        /** @var ResolvePersonRoleProfileQuery $query */
        $roleProfileId = AppraisalAssignment::query()
            ->whereIn('subject_person_id', Person::groupOf($query->personId))
            ->when($query->organizationId !== null, fn ($q) => $q->whereRelation('cycle', 'organization_id', $query->organizationId))
            ->latest('created_at')
            ->value('role_profile_id');

        if ($roleProfileId !== null) {
            $roleProfile = RoleProfile::find($roleProfileId);
            // Lần đánh giá trước dùng bản đã thu hồi thì phân tích mới theo bản đang hiệu lực của cùng vị trí, tổ chức.
            if ($roleProfile?->status === RoleProfileStatus::Retired) {
                $roleProfile = RoleProfile::where(['job_position_id' => $roleProfile->job_position_id, 'organization_id' => $roleProfile->organization_id])
                    ->where('status', RoleProfileStatus::Active)->latest('effective_from')->first();
            }
            if ($roleProfile !== null) {
                return $roleProfile;
            }
        }

        $membership = Membership::query()
            ->whereIn('person_id', Person::groupOf($query->personId))
            ->when($query->organizationId !== null, fn ($q) => $q->where('organization_id', $query->organizationId))
            ->activeNow()
            ->whereNotNull('position_id')
            ->first(['position_id', 'organization_id']);

        if ($membership === null) {
            return null;
        }

        return RoleProfile::query()
            ->where('job_position_id', $membership->position_id)
            ->where('status', RoleProfileStatus::Active->value)
            ->orderByRaw('organization_id = ? DESC', [$membership->organization_id]) // một vị trí có thể có hồ sơ ở nhiều tổ chức
            ->latest('effective_from')
            ->first();
    }
}
