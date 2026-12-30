<?php

namespace Modules\RoleProfile\Actions;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Support\SelectableCompetencies;

/** Đổi khung của bản nháp. Năng lực không thuộc khung mới chỉ bị gỡ khi người dùng đã xác nhận đúng số lượng. */
class ChangeRoleProfileFrameworkAction
{
    use AsAction;

    /** @return int số năng lực đã gỡ */
    public function handle(RoleProfile $roleProfile, string $code, int $confirmed = 0): int
    {
        return RoleProfile::whileDraft($roleProfile->id, function (RoleProfile $profile) use ($code, $confirmed) {
            $from    = $profile->framework_code;
            $outside = SelectableCompetencies::outside($profile, $code);
            if ($outside->count() !== $confirmed && $outside->isNotEmpty()) {
                throw ValidationException::withMessages(['framework_code' => "Khung này không có {$outside->count()} năng lực đang ghi trong hồ sơ. Xem danh sách bên dưới rồi xác nhận gỡ để đổi khung."]);
            }
            $outside->each->delete();
            $profile->update(['framework_code' => $code]);
            ($from !== $code || $outside->isNotEmpty()) && ActivityLogger::record('role_profile', 'framework.changed', $profile, [
                'actor_id' => auth()->id(), 'from' => $from, 'to' => $code,
                'removed'  => $outside->map->only(['competency_id', 'competency_label', 'min_level', 'target_level', 'is_mandatory'])->values()->all(),
            ]);

            return $outside->count();
        });
    }
}
