<?php

namespace Modules\GapAnalysis\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\GapAnalysis\Enums\GapCategory;
use Modules\RoleProfile\Models\RoleProfileCompetency;
use Modules\Twin\Models\TwinSnapshot;

class GapAnalysisItem extends Model
{
    use HasUuids;

    protected $fillable = [
        'gap_analysis_id',
        'role_profile_competency_id',
        'current_snapshot_id',
        'gap_category',
        'numeric_gap',
        'confidence_status',
    ];

    protected function casts(): array
    {
        return [
            'gap_category' => GapCategory::class,
            'numeric_gap'  => 'decimal:2',
        ];
    }

    /** Mức lúc phân tích. Báo cáo giả lập không có snapshot nên suy từ chênh lệch đã lưu. */
    public function currentLevel(): ?int
    {
        return $this->currentSnapshot?->proficiencyLevel?->level_value
            ?? ($this->numeric_gap === null ? null : $this->roleProfileCompetency->target_level - (int) $this->numeric_gap);
    }

    public function gapAnalysis(): BelongsTo
    {
        return $this->belongsTo(GapAnalysis::class);
    }

    public function roleProfileCompetency(): BelongsTo
    {
        return $this->belongsTo(RoleProfileCompetency::class);
    }

    public function currentSnapshot(): BelongsTo
    {
        return $this->belongsTo(TwinSnapshot::class, 'current_snapshot_id');
    }

    public function missingRequirements(): HasMany
    {
        return $this->hasMany(GapMissingRequirement::class);
    }
}
