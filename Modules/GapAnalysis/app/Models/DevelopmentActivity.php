<?php

namespace Modules\GapAnalysis\Models;

use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Evidence\Enums\EvidenceCategory;
use Modules\GapAnalysis\Enums\DevelopmentActivityStatus;
use Modules\GapAnalysis\Enums\DevelopmentActivityType;

/** Một việc học trong kế hoạch. Khóa học thì gắn ngành của cơ sở đào tạo, có thể nằm trong một đơn đặt hàng. */
class DevelopmentActivity extends Model
{
    use HasUuids;

    protected $attributes = [
        'status' => DevelopmentActivityStatus::Planned->value, 'provider_id' => null, 'training_offering_id' => null, 'training_order_id' => null, 'completed_at' => null,
    ];

    protected $fillable = ['type', 'name', 'provider_id', 'training_offering_id', 'training_order_id', 'expected_result', 'expected_evidence', 'start_date', 'due_date'];

    protected function casts(): array
    {
        return [
            'type'              => DevelopmentActivityType::class,
            'status'            => DevelopmentActivityStatus::class,
            'expected_evidence' => EvidenceCategory::class,
            'start_date'        => 'date:Y-m-d',
            'due_date'          => 'date:Y-m-d',
            'completed_at'      => 'datetime',
        ];
    }

    public function isOverdue(): bool
    {
        return $this->status->next() !== [] && $this->due_date->lt(today());
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(DevelopmentPlanGoal::class, 'development_plan_goal_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Ngành của tổ chức khác, nên bỏ giới hạn theo tổ chức. */
    public function trainingOffering(): BelongsTo
    {
        return $this->belongsTo(TrainingOffering::class)->withoutTenant();
    }

    public function trainingOrder(): BelongsTo
    {
        return $this->belongsTo(TrainingOrder::class);
    }
}
