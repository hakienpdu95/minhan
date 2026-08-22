<?php

namespace Modules\RulesEngine\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvidenceMappingParam extends Model
{
    use HasUuids;

    protected $fillable = [
        'mapping_id',
        'rule_variable_code',
        'param_value',
    ];

    protected function casts(): array
    {
        return [
            'param_value' => 'decimal:4',
        ];
    }

    public function mapping(): BelongsTo
    {
        return $this->belongsTo(EvidenceMapping::class, 'mapping_id');
    }
}
