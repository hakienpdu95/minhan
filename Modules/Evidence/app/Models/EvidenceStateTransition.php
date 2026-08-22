<?php

namespace Modules\Evidence\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvidenceStateTransition extends Model
{
    use HasUuids;

    protected $fillable = [
        'evidence_id',
        'from_status',
        'to_status',
        'transitioned_by',
        'transition_reason',
        'transitioned_at',
    ];

    protected function casts(): array
    {
        return [
            'transitioned_at' => 'datetime',
        ];
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    public function transitionedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transitioned_by');
    }
}
