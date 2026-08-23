<?php

namespace Modules\RulesEngine\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScoringRuleFamilyListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'code'           => $this->code,
            'name'           => $this->name,
            'description'    => $this->description,
            'versions_count' => $this->versions_count,

            'created_at' => $this->created_at?->format('d/m/Y'),

            'edit_url'   => route('backend.scoring-rule-families.edit', $this->resource),
            'delete_url' => route('backend.scoring-rule-families.destroy', $this->resource),
            'can_delete' => $request->user()?->can('delete', $this->resource) ?? false,
        ];
    }
}
