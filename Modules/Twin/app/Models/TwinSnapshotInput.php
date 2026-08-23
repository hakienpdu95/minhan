<?php

namespace Modules\Twin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Appraisal\Models\AppraisalCriterionResult;

class TwinSnapshotInput extends Model
{
    use HasUuids;

    protected $fillable = [
        'snapshot_id',
        'input_type',
        'reference_id',
        'contribution_weight',
    ];

    protected function casts(): array
    {
        return [
            'contribution_weight' => 'decimal:4',
        ];
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(TwinSnapshot::class, 'snapshot_id');
    }

    public function criterionResult(): BelongsTo
    {
        return $this->belongsTo(AppraisalCriterionResult::class, 'reference_id');
    }
}
