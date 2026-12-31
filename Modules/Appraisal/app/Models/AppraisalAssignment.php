<?php

namespace Modules\Appraisal\Models;

use App\Models\Concerns\FollowsSyntheticOrigin;
use App\Models\Person;
use App\Support\TwinConsent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Modules\Appraisal\Enums\AppraisalAssignmentStatus;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\RoleProfile\Models\RoleProfile;

class AppraisalAssignment extends Model
{
    use FollowsSyntheticOrigin;
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'cycle_id',
        'subject_person_id',
        'assessor_person_id',
        'role_profile_id',
        'assessment_method',
        'due_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'due_date'          => 'datetime',
            'assessment_method' => AssessmentMethod::class,
            'status'            => AppraisalAssignmentStatus::class,
            'is_synthetic'      => 'boolean',
        ];
    }

    protected function syntheticOrigin(): array
    {
        return [$this->subject_person_id, AppraisalCycle::withTrashed()->whereKey($this->cycle_id)->value('organization_id')];
    }

    public function organizationId(): string
    {
        return $this->cycle->organization_id;
    }

    /** Người được đánh giá còn đồng ý cho đơn vị của đợt. */
    public function hasConsent(): bool
    {
        return TwinConsent::allows($this->subject_person_id, $this->organizationId());
    }

    public function assertConsent(): void
    {
        TwinConsent::assert($this->subject_person_id, $this->organizationId());
    }

    /** Bỏ các phân công mà người được đánh giá chưa đồng ý hoặc đã rút. */
    public function scopeConsented(Builder $query): void
    {
        $query->whereHas('cycle', fn (Builder $cycle) => TwinConsent::limit($cycle, 'appraisal_assignments.subject_person_id', 'appraisal_cycles.organization_id'));
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(AppraisalCycle::class, 'cycle_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'subject_person_id');
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'assessor_person_id');
    }

    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class, 'role_profile_id');
    }

    public function form(): HasOne
    {
        return $this->hasOne(AppraisalForm::class, 'assignment_id');
    }

    /** Có phiếu đã chốt, tức điểm đã vào Bản sao số. Phải hủy phiếu (Bản sao số tính lại) rồi mới xóa được. */
    public function scopeScored(Builder $query): void
    {
        $query->whereHas('form', fn (Builder $form) => $form->where('status', AppraisalFormStatus::Completed));
    }

    public function scopedCompetencies(): HasMany
    {
        return $this->hasMany(AppraisalAssignmentCompetency::class, 'assignment_id');
    }

    /** @return Collection<int, string>|null năng lực được chấm; null là mọi năng lực của vị trí */
    public function competencyScope(): ?Collection
    {
        $ids = $this->scopedCompetencies()->pluck('competency_id');

        return $ids->isEmpty() ? null : $ids;
    }

    /** Người chấm chưa nộp phiếu. */
    public function isOpen(): bool
    {
        return in_array($this->form?->status, [null, AppraisalFormStatus::Draft], true);
    }

    /** Hết ngày đến hạn mới là quá hạn. */
    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_date !== null && $this->due_date->isBefore(today());
    }

    public function isSelfAssessment(): bool
    {
        return $this->subject_person_id === $this->assessor_person_id;
    }
}
