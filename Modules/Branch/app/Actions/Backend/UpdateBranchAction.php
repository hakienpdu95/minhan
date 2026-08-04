<?php

namespace Modules\Branch\Actions\Backend;

use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Branch\Data\Requests\UpdateBranchData;
use Modules\Branch\Events\BranchUpdated;
use Modules\Branch\Models\Branch;

class UpdateBranchAction
{
    use AsAction;

    /**
     * SRS01-FR-STR-001/006 (GAP_ANALYSIS_v1.0.md §3.3 STR-01): chống cycle thật
     * ở tầng Action — mã lỗi ORG_UNIT_CYCLE (SRS-01 §11).
     */
    public function handle(Branch $branch, UpdateBranchData $data): Branch
    {
        if ($data->parent_id !== null && $branch->wouldCreateCycle($data->parent_id)) {
            throw ValidationException::withMessages([
                'parent_id' => 'Không thể chọn chi nhánh này làm cha — sẽ tạo chu trình (cycle) trong cây tổ chức.',
            ]);
        }

        $branch->update([
            'parent_id'      => $data->parent_id,
            'name'           => $data->name,
            'code'           => strtoupper(trim($data->code)),
            'type'           => $data->type->value,
            'status'         => $data->status->value,
            'tax_code'       => $data->tax_code,
            'phone'          => $data->phone,
            'email'          => $data->email,
            'fax'            => $data->fax,
            'province_code'  => $data->province_code,
            'ward_code'      => $data->ward_code,
            'address'        => $data->address,
            'lat'            => $data->lat,
            'lng'            => $data->lng,
            'timezone'       => $data->timezone,
            'currency'       => $data->currency ? strtoupper($data->currency) : null,
            'opened_at'      => $data->opened_at,
            'closed_at'      => $data->closed_at,
            'effective_from' => $data->effective_from,
            'effective_to'   => $data->effective_to,
            'updated_by'     => auth()->id(),
        ]);

        event(new BranchUpdated($branch));

        return $branch;
    }
}
