<?php

namespace Modules\Appraisal\Models;

use App\Models\TrainingOrder;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Appraisal\Enums\AppraisalCycleStatus;

class AppraisalCycle extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'name',
        'start_date',
        'end_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'datetime',
            'end_date'   => 'datetime',
            'status'     => AppraisalCycleStatus::class,
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Đơn đào tạo mà đợt này đánh giá lại; null là đợt thường. */
    public function trainingOrder(): BelongsTo
    {
        return $this->belongsTo(TrainingOrder::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AppraisalAssignment::class, 'cycle_id');
    }
}
