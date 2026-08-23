<?php

namespace Modules\Twin\Models;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TwinSnapshotContext extends Model
{
    use HasUuids;

    const UPDATED_AT = null;

    protected $fillable = [
        'snapshot_id',
        'organization_relationship_id',
    ];

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(TwinSnapshot::class, 'snapshot_id');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'organization_relationship_id');
    }
}
