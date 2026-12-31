<?php

namespace Modules\RulesEngine\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ScoringRuleFamily extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'description',
    ];

    public function versions(): HasMany
    {
        return $this->hasMany(ScoringRuleVersion::class, 'rule_family_id');
    }
}
