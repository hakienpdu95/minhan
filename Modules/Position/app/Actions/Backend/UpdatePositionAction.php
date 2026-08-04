<?php

namespace Modules\Position\Actions\Backend;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Position\Data\Requests\UpdatePositionData;
use Modules\Position\Models\Position;

class UpdatePositionAction
{
    use AsAction;

    /** SRS01-FR-STR-006 (GAP_ANALYSIS_v1.0.md §3.3 STR-03): chống cycle qua manager_position_id. */
    public function handle(Position $position, UpdatePositionData $data): Position
    {
        if ($data->manager_position_id !== null && $position->wouldCreateCycle($data->manager_position_id)) {
            throw ValidationException::withMessages([
                'manager_position_id' => 'Không thể chọn vị trí này làm quản lý trực tiếp — sẽ tạo chu trình (cycle) trong reporting line.',
            ]);
        }

        $position->update([
            'department_id'       => $data->department_id,
            'job_title_id'        => $data->job_title_id,
            'manager_position_id' => $data->manager_position_id,
            'code'                => strtoupper(trim($data->code)),
            'title'               => $data->title,
            'headcount'           => $data->headcount,
            'status'              => $data->status->value,
            'effective_from'      => $data->effective_from,
            'effective_to'        => $data->effective_to,
            'updated_by'          => auth()->id(),
        ]);

        return $position;
    }
}
