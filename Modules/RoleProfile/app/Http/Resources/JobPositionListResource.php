<?php

namespace Modules\RoleProfile\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobPositionListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'name'                => $this->name,
            'code'                => $this->code,
            'job_category_label'  => $this->jobCategory ? $this->jobCategory->code . ' — ' . $this->jobCategory->name : null,
            'organization_name'   => $this->organization?->name,

            'status_value' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_badge' => $this->status->badgeClass(),

            'created_at' => $this->created_at?->format('d/m/Y'),

            'edit_url'   => route('backend.job-positions.edit', $this->resource),
            'delete_url' => route('backend.job-positions.destroy', $this->resource),
            'can_delete' => $request->user()?->can('delete', $this->resource) ?? false,
        ];
    }
}
