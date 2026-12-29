<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CompetencyVersion extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'competency_id',
        'version_number',
        'name',
        'definition',
        'scope_and_exclusion',
        'status',
        'effective_from',
        'effective_to',
        'lead_agencies',
        'target_audience',
        'assessment_basis',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'datetime',
            'effective_to'   => 'datetime',
        ];
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class);
    }

    public function proficiencyLevels(): HasMany
    {
        return $this->hasMany(ProficiencyLevel::class)->orderBy('level_value');
    }

    public function skillVersions(): HasMany
    {
        return $this->hasMany(SkillVersion::class)->orderBy('sort_order');
    }

    public function frameworkCompetencies(): HasMany
    {
        return $this->hasMany(FrameworkCompetency::class);
    }
}
