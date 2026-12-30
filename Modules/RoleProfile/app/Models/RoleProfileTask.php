<?php

namespace Modules\RoleProfile\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoleProfileTask extends Model
{
    use HasUuids;

    protected $fillable = [
        'order_column',
        'role_profile_id',
        'name',
        'description',
        'expected_output',
        'evaluation_criteria',
    ];

    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class);
    }
}
