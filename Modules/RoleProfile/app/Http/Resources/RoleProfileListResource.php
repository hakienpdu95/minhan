<?php

namespace Modules\RoleProfile\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoleProfileListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'job_position_name'  => $this->jobPosition->name,
            'job_position_code'  => $this->jobPosition->code,
            'version'            => $this->version,
            'organization_name'  => $this->organization?->name,
            'tasks_count'        => $this->tasks_count,
            'competencies_count' => $this->competencies_count,
            'open_issues_count'  => $this->open_issues_count,

            'status_value' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_badge' => $this->status->badgeClass(),

            'created_at' => $this->created_at?->format('d/m/Y'),

            'edit_url'   => route('backend.role-profiles.edit', $this->resource),
            'delete_url' => route('backend.role-profiles.destroy', $this->resource),
            'can_delete' => $this->resource->isDraft() && ($request->user()?->can('delete', $this->resource) ?? false),
        ];
    }
}
