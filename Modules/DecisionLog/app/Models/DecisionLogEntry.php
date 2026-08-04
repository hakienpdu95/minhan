<?php

namespace Modules\DecisionLog\Models;

use App\Models\User;
use App\Shared\Tenancy\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Audit trail thuần, append-only — giống Modules/Deployment/app/Models/DeploymentLog.php. */
class DecisionLogEntry extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = [
        'organization_id',
        'open_decision_id',
        'chosen_option',
        'rationale',
        'decided_by',
        'decided_at',
        'created_at',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->created_at ??= now();
            $model->decided_at ??= now();
        });
    }

    public function openDecision(): BelongsTo
    {
        return $this->belongsTo(OpenDecision::class);
    }

    public function decidedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
