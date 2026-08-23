<?php

namespace Modules\GapAnalysis\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\GapAnalysis\Enums\MissingRequirementType;

class GapMissingRequirement extends Model
{
    use HasUuids;

    protected $fillable = [
        'gap_analysis_item_id',
        'missing_type',
        'criterion_id',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'missing_type' => MissingRequirementType::class,
        ];
    }

    public function gapAnalysisItem(): BelongsTo
    {
        return $this->belongsTo(GapAnalysisItem::class);
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(Criterion::class);
    }
}
