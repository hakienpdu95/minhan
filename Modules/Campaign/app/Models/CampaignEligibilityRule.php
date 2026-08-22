<?php

namespace Modules\Campaign\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Campaign\Enums\EligibilityOperator;

class CampaignEligibilityRule extends Model
{
    use HasUuids;

    use SoftDeletes;

    protected $fillable = [
        'campaign_id',
        'attribute_name',
        'operator',
        'attribute_value',
    ];

    protected function casts(): array
    {
        return [
            'operator' => EligibilityOperator::class,
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PilotCampaign::class, 'campaign_id');
    }
}
