<?php

namespace Modules\CompetencyFramework\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Competency extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'domain_id',
        'code',
        'name',
        'definition',
        'scope_and_exclusion',
    ];

    public function domain(): BelongsTo
    {
        return $this->belongsTo(CompetencyDomain::class, 'domain_id');
    }

    public function proficiencyLevels(): HasMany
    {
        return $this->hasMany(ProficiencyLevel::class, 'competency_id')->orderBy('level_value');
    }
}
