<?php

namespace Modules\Appraisal\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppraisalFormListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->status;
        $method = $this->assignment->assessment_method;

        return [
            'id'           => $this->id,
            'cycle_name'   => $this->assignment->cycle->name,
            'subject_name' => $this->assignment->subject->full_name,

            'method_value' => $method->value,
            'method_label' => $method->label(),
            'method_badge' => $method->badgeClass(),

            'status_value' => $status->value,
            'status_label' => $status->label(),
            'status_badge' => $status->badgeClass(),

            'created_at' => $this->created_at?->format('d/m/Y'),

            'show_url' => route('backend.appraisal-forms.show', $this->resource),
        ];
    }
}
