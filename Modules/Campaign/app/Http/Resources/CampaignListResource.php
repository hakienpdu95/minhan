<?php

namespace Modules\Campaign\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CampaignListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->status;

        return [
            'id'                => $this->id,
            'name'              => $this->name,
            'organization_name' => $this->organization?->name,
            'start_date'        => $this->start_date?->format('d/m/Y'),
            'end_date'          => $this->end_date?->format('d/m/Y'),
            'participants_count' => $this->participants_count,

            'status_value' => $status->value,
            'status_label' => $status->label(),
            'status_badge' => $status->badgeClass(),

            'created_at' => $this->created_at?->format('d/m/Y'),

            'edit_url'         => route('backend.campaigns.edit', $this->resource),
            'participants_url' => route('backend.campaigns.participants.index', $this->resource),
            'delete_url'       => route('backend.campaigns.destroy', $this->resource),
            'can_delete'       => $request->user()?->can('delete', $this->resource) ?? false,
        ];
    }
}
