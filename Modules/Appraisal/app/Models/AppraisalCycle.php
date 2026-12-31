<?php

namespace Modules\Appraisal\Models;

use App\Models\Person;
use App\Models\TrainingOrder;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Enums\AppraisalFormStatus;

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

    /** Mọi dòng hồ sơ của những người được chấm trong đợt, kể cả dòng đã gộp. @return list<string> */
    public function personIds(): array
    {
        $subjects = $this->assignments()->distinct()->pluck('subject_person_id');
        $roots    = Person::whereIn('id', $subjects)->pluck('merged_into_person_id')->filter()->merge($subjects)->unique();

        return Person::whereIn('id', $roots)->orWhereIn('merged_into_person_id', $roots)->pluck('id')->all();
    }

    /**
     * Trạng thái theo đúng việc đã làm: chưa giao ai là đang lên kế hoạch, còn phiếu chưa chốt là đang chạy, chốt hết là hoàn thành.
     * Phiếu đã hủy không tính là còn việc. Gọi sau mỗi lần giao, xóa phân công, chốt hoặc hủy phiếu.
     */
    public function refreshStatus(): void
    {
        if ($this->status === AppraisalCycleStatus::Cancelled) {
            return;
        }
        $forms = $this->assignments()->with('form')->get()->map(fn (AppraisalAssignment $a) => $a->form?->status);
        $open  = $forms->reject(fn (?AppraisalFormStatus $s) => $s === AppraisalFormStatus::Completed || $s === AppraisalFormStatus::Voided);
        $this->update(['status' => match (true) {
            $forms->isEmpty()                                                  => AppraisalCycleStatus::Planning,
            $open->isEmpty() && $forms->contains(AppraisalFormStatus::Completed) => AppraisalCycleStatus::Completed,
            default                                                            => AppraisalCycleStatus::Active,
        }]);
    }
}
