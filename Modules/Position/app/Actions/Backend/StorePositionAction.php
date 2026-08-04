<?php

namespace Modules\Position\Actions\Backend;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\JobTitle\Models\JobTitle;
use Modules\Position\Data\Requests\StorePositionData;
use Modules\Position\Models\Position;

class StorePositionAction
{
    use AsAction;

    public function handle(StorePositionData $data): Position
    {
        $title = $data->title;
        if ($title === '' && $data->job_title_id) {
            $title = JobTitle::withoutTenant()->find($data->job_title_id)?->name ?? $title;
        }

        return Position::create([
            'department_id'        => $data->department_id,
            'job_title_id'         => $data->job_title_id,
            'manager_position_id'  => $data->manager_position_id,
            'code'                 => strtoupper(trim($data->code)),
            'title'                => $title,
            'headcount'            => $data->headcount,
            'status'               => $data->status->value,
            'effective_from'       => $data->effective_from,
            'effective_to'         => $data->effective_to,
            'created_by'           => auth()->id(),
            'updated_by'           => auth()->id(),
        ]);
    }
}
