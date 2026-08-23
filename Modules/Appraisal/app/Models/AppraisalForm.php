<?php

namespace Modules\Appraisal\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;

class AppraisalForm extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'assignment_id',
        'framework_version_id',
        'overall_comments',
        'status',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'status'       => AppraisalFormStatus::class,
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(AppraisalAssignment::class, 'assignment_id');
    }

    public function frameworkVersion(): BelongsTo
    {
        return $this->belongsTo(CompetencyFramework::class, 'framework_version_id');
    }

    public function criterionResults(): HasMany
    {
        return $this->hasMany(AppraisalCriterionResult::class, 'form_id');
    }
}
