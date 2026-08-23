<?php

namespace Modules\Twin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class TwinUpdateEvent extends Model
{
    use HasUuids;

    protected $fillable = [
        'event_type',
        'source_object_type',
        'source_object_id',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(TwinSnapshot::class, 'trigger_event_id');
    }

    public function sourceAppraisalForm(): ?AppraisalForm
    {
        if ($this->source_object_type !== 'appraisal_form') {
            return null;
        }

        return AppraisalForm::with('assignment.assessor')->find($this->source_object_id);
    }

    public function sourceEvidence(): ?Evidence
    {
        if ($this->source_object_type !== 'evidence') {
            return null;
        }

        return Evidence::with('verification')->find($this->source_object_id);
    }

    public function sourceMapping(): ?EvidenceCriterionMapping
    {
        if ($this->source_object_type !== 'evidence_criterion_mapping') {
            return null;
        }

        return EvidenceCriterionMapping::with(['evidence', 'criterion'])->find($this->source_object_id);
    }
}
