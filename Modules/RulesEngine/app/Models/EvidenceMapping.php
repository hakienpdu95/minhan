<?php

namespace Modules\RulesEngine\Models;

use App\Models\Person;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyFramework;

class EvidenceMapping extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'person_id',
        'evidence_id',
        'competency_id',
        'rule_family_id',
        'rule_version_id',
        'framework_version_id',
        'organization_id',
        'status',
    ];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class);
    }

    public function ruleFamily(): BelongsTo
    {
        return $this->belongsTo(ScoringRuleFamily::class, 'rule_family_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(ScoringRuleVersion::class, 'rule_version_id');
    }

    public function frameworkVersion(): BelongsTo
    {
        return $this->belongsTo(CompetencyFramework::class, 'framework_version_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function params(): HasMany
    {
        return $this->hasMany(EvidenceMappingParam::class, 'mapping_id');
    }
}
