<?php

namespace Modules\CompetencyFramework\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompetencyFrameworkListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->status;

        return [
            'id'            => $this->id,
            'code'          => $this->code,
            'name'          => $this->name,
            'version'       => $this->version,
            'competencies_count' => $this->competencies_count,

            'status_value' => $status->value,
            'status_label' => $status->label(),
            'status_badge' => $status->badgeClass(),

            'created_at' => $this->created_at?->format('d/m/Y'),

            'edit_url'   => route('backend.competency-frameworks.edit', $this->resource),
            'delete_url' => route('backend.competency-frameworks.destroy', $this->resource),
            'can_delete' => $status->isEditable() && ($request->user()?->can('delete', $this->resource) ?? false),
        ];
    }
}
