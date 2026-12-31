<?php

namespace Modules\Evidence\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EvidenceListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $category = $this->evidence_category;
        $intake   = $this->intake_status;
        $verification = $this->verification;

        return [
            'id'    => $this->id,
            'title' => $this->title,

            'category_value' => $category->value,
            'category_label' => $category->label(),

            'source_category_label' => $this->source?->source_category?->label(),

            'intake_status_value' => $intake->value,
            'intake_status_label' => $this->resource->intakeLabel(),
            'intake_status_badge' => $this->resource->intakeBadge(),
            'intake_processing'   => $intake->isProcessing(),

            'verification_status_value' => $verification?->verification_status?->value,
            'verification_status_label' => $verification?->verification_status?->label(),
            'verification_status_badge' => $verification?->verification_status?->badgeClass(),

            'files_count' => $this->files->count(),

            'received_at' => $this->received_at?->format('d/m/Y'),

            'show_url'          => route('backend.evidences.show', $this->resource),
            'download_all_url'  => route('backend.evidences.download-all', $this->resource),
            'delete_url'        => route('backend.evidences.destroy', $this->resource),
            'can_delete'        => $request->user()?->can('delete', $this->resource) ?? false,
            'has_valid_file'    => $this->files->contains(fn ($f) => $f->isValid()),
        ];
    }
}
