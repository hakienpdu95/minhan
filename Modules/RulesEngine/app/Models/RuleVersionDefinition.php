<?php

namespace Modules\RulesEngine\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RuleVersionDefinition extends Model
{
    use HasUuids;

    protected $fillable = [
        'rule_version_id',
        'variable_code',
        'variable_name',
        'data_type',
        'is_required',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'value'       => 'decimal:4',
        ];
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(ScoringRuleVersion::class, 'rule_version_id');
    }
}
