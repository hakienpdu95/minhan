<?php

namespace Modules\RoleProfile\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\RoleProfile\Data\UpdateJobPositionData;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;

class UpdateJobPositionAction
{
    use AsAction;

    public function handle(JobPosition $jobPosition, UpdateJobPositionData $data): JobPosition
    {
        JobPosition::assertCodeFree($jobPosition->organization_id, $data->code, $jobPosition->id);
        $attributes = [
            'job_category_id' => $this->resolveJobCategoryId($data->job_category_code),
            'code'             => $data->code,
            'name'             => $data->name,
            'status'           => $data->status->value,
        ];

        if ($data->sector_type !== null) {
            $attributes['sector_type'] = $data->sector_type->value;
        }

        $jobPosition->update($attributes);

        return $jobPosition;
    }

    private function resolveJobCategoryId(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        return JobCategory::where('code', $code)->value('id');
    }
}
