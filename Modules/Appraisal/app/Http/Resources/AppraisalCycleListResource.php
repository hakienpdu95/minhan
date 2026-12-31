<?php

namespace Modules\Appraisal\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Appraisal\Support\CycleResults;

class AppraisalCycleListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status    = $this->status;
        $total     = $this->assignments_count;
        $submitted = $this->submitted_assignments_count;

        return [
            'id'                 => $this->id,
            'name'               => $this->name,
            'organization_name'  => $this->organization?->name,
            'start_date'         => $this->start_date?->format('d/m/Y'),
            'end_date'           => $this->end_date?->format('d/m/Y'),
            'assignments_count'  => $total,
            'submitted_count'    => $submitted,
            'progress_percent'   => $total > 0 ? (int) round($submitted / $total * 100) : 0,

            'status_value' => $status->value,
            'status_label' => $status->label(),
            'status_badge' => $status->badgeClass(),

            'created_at' => $this->created_at?->format('d/m/Y'),

            // Có phiếu đã chốt thì mới có kết quả để xem.
            'result_links'  => $this->completed_assignments_count > 0 ? CycleResults::links($this->resource, $request->user()) : null,
            'dashboard_url' => route('backend.appraisal-cycles.dashboard', $this->resource),
            'edit_url'      => route('backend.appraisal-cycles.edit', $this->resource),
            'delete_url'    => route('backend.appraisal-cycles.destroy', $this->resource),
            'can_delete'    => $request->user()?->can('delete', $this->resource) ?? false,
        ];
    }
}
