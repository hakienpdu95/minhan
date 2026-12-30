<?php

namespace Modules\User\Actions;

use App\Enums\RoleEnum;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;

/** Gán địa bàn theo vai trò; đổi sang vai trò khác thì địa bàn cũ bị gỡ. */
class SyncUserAreasAction
{
    use AsAction;

    public function handle(User $user, string $systemRole, array $wardCodes, array $zoneIds): void
    {
        $wards = $user->wards()->sync($systemRole === RoleEnum::WardOfficer->value ? $wardCodes : []);
        $zones = $user->industrialZones()->sync($systemRole === RoleEnum::ZoneManager->value ? $zoneIds : []);

        $added   = [...$wards['attached'], ...$zones['attached']];
        $removed = [...$wards['detached'], ...$zones['detached']];
        if ($added !== [] || $removed !== []) {
            ActivityLogger::record('iam', 'user.areas_changed', $user, ['added' => implode(',', $added), 'removed' => implode(',', $removed)]);
        }
    }
}
