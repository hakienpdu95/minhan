<?php

namespace Modules\RoleProfile\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Models\RoleProfile;

/** Chỉ xóa bản nháp: bản đã ban hành là căn cứ của đánh giá, ứng viên và là bản nguồn của phiên bản sau. */
class DestroyRoleProfileAction
{
    use AsAction;

    public function handle(RoleProfile $roleProfile): string
    {
        return RoleProfile::whileDraft($roleProfile->id, function (RoleProfile $profile) {
            $profile->delete();
            ActivityLogger::record('role_profile', 'version.deleted', $profile, ['actor_id' => auth()->id(), 'version' => $profile->version, 'status' => $profile->status->value]);

            return $profile->version;
        }, RoleProfile::UNDELETABLE);
    }
}
