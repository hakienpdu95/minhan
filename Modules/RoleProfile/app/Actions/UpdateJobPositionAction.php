<?php

namespace Modules\RoleProfile\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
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

        DB::transaction(function () use ($jobPosition, $attributes) {
            $jobPosition->fill($attributes);
            $to   = $jobPosition->getDirty();
            $from = array_intersect_key($jobPosition->getRawOriginal(), $to);
            $jobPosition->save();
            $to && ActivityLogger::record('role_profile', 'position.updated', $jobPosition, ['actor_id' => auth()->id(), 'from' => $from, 'to' => $to]);
        });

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
