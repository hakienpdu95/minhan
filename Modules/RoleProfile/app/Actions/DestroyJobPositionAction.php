<?php

namespace Modules\RoleProfile\Actions;

use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Models\JobPosition;

class DestroyJobPositionAction
{
    use AsAction;

    public function handle(JobPosition $jobPosition): string
    {
        if ($usage = $jobPosition->usage()) {
            throw ValidationException::withMessages(['position' => "Không xóa được vì vị trí đang có {$usage}. Không dùng nữa thì chuyển sang \"Ngừng sử dụng\"."]);
        }
        $name = $jobPosition->name;
        DB::transaction(function () use ($jobPosition) {
            $jobPosition->delete();
            ActivityLogger::record('role_profile', 'position.deleted', $jobPosition, ['actor_id' => auth()->id()] + $jobPosition->only(['code', 'name', 'organization_id']));
        });

        return $name;
    }
}
