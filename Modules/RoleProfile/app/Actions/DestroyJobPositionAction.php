<?php

namespace Modules\RoleProfile\Actions;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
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
        $jobPosition->delete();

        return $name;
    }
}
