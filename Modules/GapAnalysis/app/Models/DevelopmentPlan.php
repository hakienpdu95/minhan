<?php

namespace Modules\GapAnalysis\Models;

use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\User;
use App\Support\RealDataGate;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Modules\GapAnalysis\Enums\DevelopmentActivityStatus;
use Modules\GapAnalysis\Enums\DevelopmentPlanStatus;

/** Kế hoạch học tập của một người, lập từ một báo cáo khoảng cách. Hiện chỉ nhận người giả lập, xem RealDataGate. */
class DevelopmentPlan extends Model
{
    use HasUuids;

    protected $attributes = ['status' => DevelopmentPlanStatus::Draft->value, 'approved_by' => null, 'approved_at' => null, 'closed_note' => null];

    protected $fillable = ['person_id', 'gap_analysis_id', 'name', 'start_date', 'target_date', 'created_by', 'edited_by'];

    protected function casts(): array
    {
        return [
            'status'       => DevelopmentPlanStatus::class,
            'is_synthetic' => 'boolean',
            'start_date'   => 'date:Y-m-d',
            'target_date'  => 'date:Y-m-d',
            'approved_at'  => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $plan) {
            // Người chưa có số định danh cũng bị coi là dữ liệu thật.
            $plan->is_synthetic = PersonIdentifier::where('person_id', $plan->person_id)->where('is_synthetic', true)->exists();
            RealDataGate::assertAllowed($plan->is_synthetic);
        });
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** Báo cáo bị xóa mềm vẫn là căn cứ của kế hoạch. */
    public function gapAnalysis(): BelongsTo
    {
        return $this->belongsTo(GapAnalysis::class)->withTrashed();
    }

    public function goals(): HasMany
    {
        return $this->hasMany(DevelopmentPlanGoal::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Hoạt động còn tính, bỏ những hoạt động đã hủy. Cần nạp sẵn goals.activities. */
    public function activities(): Collection
    {
        return $this->goals->flatMap->activities->reject(fn (DevelopmentActivity $a) => $a->status === DevelopmentActivityStatus::Cancelled)->values();
    }

    /** @return array{done: int, total: int, percent: int, overdue: int} */
    public function progress(): array
    {
        $activities = $this->activities();
        $done       = $activities->where('status', DevelopmentActivityStatus::Completed)->count();
        $total      = $activities->count();

        return [
            'done'    => $done,
            'total'   => $total,
            'percent' => $total > 0 ? intdiv($done * 100, $total) : 0,
            'overdue' => $this->status->isOpen() ? $activities->filter->isOverdue()->count() : 0,
        ];
    }
}
