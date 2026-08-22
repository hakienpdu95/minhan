<?php

namespace Modules\RulesEngine\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\RulesEngine\Support\RuleVersionNumber;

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

    public function nextMajorVersion(): string
    {
        $maxMajor = $this->versions()->withTrashed()->get()
            ->map(fn (ScoringRuleVersion $v) => RuleVersionNumber::parse($v->version_number)[0])
            ->max();

        return RuleVersionNumber::format(($maxMajor ?? 0) + 1, 0);
    }
}
