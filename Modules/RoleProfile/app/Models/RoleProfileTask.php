<?php

namespace Modules\RoleProfile\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\RoleProfile\Enums\TaskComplexityLevel;
use Modules\RoleProfile\Enums\TaskRiskLevel;

class RoleProfileTask extends Model
{
    use HasUuids;

    protected $fillable = [
        'order_column',
        'role_profile_id',
        'name',
        'frequency',
        'description',
        'expected_output',
        'evaluation_criteria',
        'complexity_level',
        'risk_level',
    ];

    protected function casts(): array
    {
        return [
            'complexity_level' => TaskComplexityLevel::class,
            'risk_level'       => TaskRiskLevel::class,
        ];
    }

    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class);
    }
}
