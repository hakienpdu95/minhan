<?php

namespace Modules\RulesEngine\Models;

use App\Foundation\Models\TenantAwareModel;
use App\Models\Person;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyFramework;

class EvidenceMapping extends TenantAwareModel
{
    use HasUuids;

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

    public function params(): HasMany
    {
        return $this->hasMany(EvidenceMappingParam::class, 'mapping_id');
    }
}
