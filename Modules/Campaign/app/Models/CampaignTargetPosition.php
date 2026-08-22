<?php

namespace Modules\Campaign\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CampaignTargetPosition extends Model
{
    use HasUuids;

    use SoftDeletes;

    protected $fillable = [
        'campaign_id',
        'position_id',
        'target_quota',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PilotCampaign::class, 'campaign_id');
    }
}
