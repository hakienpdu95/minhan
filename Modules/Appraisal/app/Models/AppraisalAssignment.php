<?php

namespace Modules\Appraisal\Models;

use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Appraisal\Enums\AppraisalAssignmentStatus;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\RoleProfile\Models\RoleProfile;

class AppraisalAssignment extends Model
{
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
        ];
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

    public function isSelfAssessment(): bool
    {
        return $this->subject_person_id === $this->assessor_person_id;
    }
}
