<?php

namespace Modules\Department\Actions\Backend;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Department\Data\Requests\UpdateDepartmentData;
use Modules\Department\Events\DepartmentUpdated;
use Modules\Department\Models\Department;

class UpdateDepartmentAction
{
    use AsAction;

    /**
     * SRS01-FR-STR-001/006 (GAP_ANALYSIS_v1.0.md §3.3 STR-01): chống cycle thật
     * ở tầng Action, không chỉ ở dropdown UI — mã lỗi ORG_UNIT_CYCLE (SRS-01 §11).
     */
    public function handle(Department $dept, UpdateDepartmentData $data): Department
    {
        if ($data->parent_id !== null && $dept->wouldCreateCycle($data->parent_id)) {
            throw ValidationException::withMessages([
                'parent_id' => 'Không thể chọn đơn vị này làm cha — sẽ tạo chu trình (cycle) trong cây tổ chức.',
            ]);
        }

        $dept->update([
            'parent_id'       => $data->parent_id,
            'branch_id'       => $data->branch_id,
            'name'            => $data->name,
            'code'            => strtoupper(trim($data->code)),
            'function'        => $data->function?->value,
            'status'          => $data->status->value,
            'merged_into_id'  => $data->merged_into_id,
            'budget_code'     => $data->budget_code,
            'headcount_limit' => $data->headcount_limit,
            'description'     => $data->description,
            'internal_phone'  => $data->internal_phone,
            'internal_email'  => $data->internal_email,
            'effective_from'  => $data->effective_from,
            'effective_to'    => $data->effective_to,
            'updated_by'      => auth()->id(),
        ]);

        event(new DepartmentUpdated($dept));

        return $dept;
    }
}
