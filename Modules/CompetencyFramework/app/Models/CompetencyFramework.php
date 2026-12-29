<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class CompetencyFramework extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'version',
        'status',
        'scoring_rule_version_id',
        'effective_from',
        'effective_to',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'status'         => CompetencyFrameworkStatus::class,
            'effective_from' => 'datetime',
            'effective_to'   => 'datetime',
        ];
    }

    public function scoringRuleVersion(): BelongsTo
    {
        return $this->belongsTo(ScoringRuleVersion::class);
    }

    public function frameworkCompetencies(): HasMany
    {
        return $this->hasMany(FrameworkCompetency::class, 'framework_version_id');
    }
}
