<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class Criterion extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'criteria';

    protected $fillable = [
        'proficiency_level_id',
        'skill_version_id',
        'name',
        'description',
        'is_critical',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_critical' => 'boolean',
            'sort_order'  => 'integer',
        ];
    }

    public function proficiencyLevel(): BelongsTo
    {
        return $this->belongsTo(ProficiencyLevel::class, 'proficiency_level_id');
    }

    /** Trống = tiêu chí chung của Bộ chuẩn. */
    public function skillVersion(): BelongsTo
    {
        return $this->belongsTo(SkillVersion::class);
    }

    public function baselineEvidenceRules(): HasMany
    {
        return $this->hasMany(BaselineEvidenceRule::class, 'criterion_id');
    }

    public function evidenceMappings(): HasMany
    {
        return $this->hasMany(EvidenceCriterionMapping::class);
    }
}
