<?php

namespace Modules\Appraisal\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class AppraisalResultEvidence extends Model
{
    use HasUuids;

    protected $table = 'appraisal_result_evidences';

    protected $fillable = [
        'criterion_result_id',
        'mapping_id',
        'justification_reason',
    ];

    public function criterionResult(): BelongsTo
    {
        return $this->belongsTo(AppraisalCriterionResult::class, 'criterion_result_id');
    }

    public function mapping(): BelongsTo
    {
        return $this->belongsTo(EvidenceCriterionMapping::class, 'mapping_id');
    }
}
