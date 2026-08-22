<?php

namespace Modules\RoleProfile\Actions;

use App\Enums\PermissionEnum as P;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Data\StoreJobPositionData;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;

class StoreJobPositionAction
{
    use AsAction;

    public function handle(User $actor, StoreJobPositionData $data): JobPosition
    {
        $organizationId = $actor->can(P::CFM_FULL->value)
            ? $data->organization_id
            : $actor->organization_id;

        return JobPosition::create([
            'organization_id' => $organizationId,
            'job_category_id' => $this->resolveJobCategoryId($data->job_category_code),
            'code'             => $data->code,
            'name'             => $data->name,
            'status'           => $data->status->value,
        ]);
    }

    private function resolveJobCategoryId(?string $code): ?int
    {
        if ($code === null) {
            return null;
        }

        return JobCategory::where('code', $code)->value('id');
    }
}
