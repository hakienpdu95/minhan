<?php

namespace Modules\Appraisal\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\CompetencyFramework\Models\ProficiencyLevel;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class AppraisalCriterionResult extends Model
{
    use HasUuids;

    protected $fillable = [
        'form_id',
        'criterion_id',
        'competency_id',
        'proficiency_level_id',
        'numeric_score',
        'confidence_level',
        'assessor_notes',
        'is_insufficient_data',
    ];

    protected function casts(): array
    {
        return [
            'numeric_score'         => 'integer',
            'confidence_level'      => 'integer',
            'is_insufficient_data'  => 'boolean',
        ];
    }

    /** Năng lực bị đánh dấu "chưa đủ căn cứ" trong một đợt, nhiều lượt đứng trước. Chỉ tính người còn đồng ý. @return Collection<string, int> tên năng lực => số lượt */
    public static function unclearIn(AppraisalCycle $cycle): Collection
    {
        return self::query()->where('is_insufficient_data', true)
            ->whereHas('form', fn ($q) => $q->where('status', '!=', AppraisalFormStatus::Voided)->whereHas('assignment', fn ($a) => $a->where('cycle_id', $cycle->id)->consented()))
            ->with('competency')->get()->countBy('competency.name')->sortDesc()->toBase();
    }

    /** Có minh chứng đã viện dẫn mà nay bị bác, thu hồi hoặc hết hạn. Bản sao số và trang so điểm cùng dùng. */
    public function citesInvalidEvidence(): bool
    {
        return $this->resultEvidences->pluck('mapping')->filter()->contains(fn (EvidenceCriterionMapping $mapping) => $mapping->status === EvidenceCriterionMappingStatus::Rejected
            || in_array($mapping->evidence?->verification?->verification_status, [EvidenceVerificationStatus::Revoked, EvidenceVerificationStatus::Expired], true));
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(AppraisalForm::class, 'form_id');
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(Criterion::class);
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class);
    }

    public function proficiencyLevel(): BelongsTo
    {
        return $this->belongsTo(ProficiencyLevel::class);
    }

    public function resultEvidences(): HasMany
    {
        return $this->hasMany(AppraisalResultEvidence::class, 'criterion_result_id');
    }
}
