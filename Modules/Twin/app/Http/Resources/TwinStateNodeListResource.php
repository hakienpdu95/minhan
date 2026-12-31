<?php

namespace Modules\Twin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TwinStateNodeListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $snapshot = $this->currentSnapshot;
        $level    = $snapshot?->proficiencyLevel;

        return [
            'id'             => $this->id,
            'person_name'    => $this->person->full_name,
            'competency_name' => $this->competency->name,

            'level_code'          => $snapshot?->levelValue() === 0 ? $snapshot->levelLabel() : $level?->level_code,
            'below_first_level' => $snapshot?->levelValue() === 0,
            'organization_name' => $this->organization->name,
            'has_invalidated'     => (bool) $snapshot?->has_invalidated_inputs,
            'numeric_score'       => $snapshot?->numeric_score,
            'confidence_level'    => $snapshot?->confidence_level,
            'updated_at'          => $snapshot?->created_at?->format('d/m/Y H:i'),

            'show_url' => route('backend.twin.nodes.show', $this->resource),
        ];
    }
}
