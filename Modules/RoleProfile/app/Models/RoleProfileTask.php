<?php

namespace Modules\RoleProfile\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoleProfileTask extends Model
{
    protected $fillable = [
        'role_profile_id',
        'name',
        'frequency',
        'description',
    ];

    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class);
    }
}
