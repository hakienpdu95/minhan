<?php

namespace Modules\Appraisal\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\CompetencyFramework\Models\ProficiencyLevel;

class AppraisalCriterionResult extends Model
{
    use HasUuids;

    protected $fillable = [
        'form_id',
        'criterion_id',
        'competency_id',
        'proficiency_level_id',
        'numeric_score',
        'confidence_level',
        'assessor_notes',
        'is_insufficient_data',
    ];

    protected function casts(): array
    {
        return [
            'numeric_score'         => 'integer',
            'confidence_level'      => 'integer',
            'is_insufficient_data'  => 'boolean',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(AppraisalForm::class, 'form_id');
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(Criterion::class);
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class);
    }

    public function proficiencyLevel(): BelongsTo
    {
        return $this->belongsTo(ProficiencyLevel::class);
    }

    public function resultEvidences(): HasMany
    {
        return $this->hasMany(AppraisalResultEvidence::class, 'criterion_result_id');
    }
}
